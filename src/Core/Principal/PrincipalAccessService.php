<?php
/**
 * Administrator–Principal authorization (P8.2; P-04…P-08).
 *
 * Association is explicit and stored separately from the Principal. A
 * WordPress Administrator is never automatically authorized: every check
 * reads an active association row. Each Principal is independently
 * enforceable, so one account may hold grants for several Principals
 * without inheriting access to the others.
 *
 * @package SMA\Core\Principal
 */

namespace SMA\Core\Principal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PrincipalAccessService {

	const REASON_NO_PRINCIPAL          = 'no_principal';
	const REASON_NOT_AUTHORIZED        = 'not_authorized';
	const REASON_PRINCIPAL_INACTIVE    = 'principal_inactive';
	const REASON_PROVIDER_INVALID      = 'provider_invalid';
	const REASON_PROVIDER_UNAVAILABLE  = 'provider_unavailable';
	const REASON_TARGET_NOT_ADMIN      = 'target_not_administrator';
	const REASON_ALREADY_CLAIMED       = 'principal_already_claimed';
	const REASON_INVALID_INPUT         = 'invalid_input';

	/** @var PrincipalRepositoryInterface */
	private $repository;

	/**
	 * @param PrincipalRepositoryInterface|null $repository
	 */
	public function __construct( PrincipalRepositoryInterface $repository = null ) {
		$this->repository = $repository instanceof PrincipalRepositoryInterface
			? $repository
			: new WpPrincipalRepository();
	}

	/**
	 * @return PrincipalRepositoryInterface
	 */
	public function repository() {
		return $this->repository;
	}

	/**
	 * Every Principal the account is explicitly authorized to manage.
	 * Provider-invalid records are included so an administrator can see and
	 * revalidate them; selecting one still fails closed in authorize().
	 *
	 * @param int $userId
	 * @return Principal[]
	 */
	public function principalsFor( $userId ) {
		return $this->repository->activePrincipalsForUser( (int) $userId );
	}

	/**
	 * Server-side decision for one specific Principal context.
	 *
	 * @param int    $userId
	 * @param string $principalKey
	 * @return array{ok: bool, principal: Principal|null, reason: string}
	 */
	public function authorize( $userId, $principalKey ) {
		$userId       = (int) $userId;
		$principalKey = is_string( $principalKey ) ? trim( $principalKey ) : '';
		if ( $userId < 1 || '' === $principalKey ) {
			return $this->deny( self::REASON_INVALID_INPUT );
		}

		$principal = $this->repository->findByKey( $principalKey );
		if ( null === $principal ) {
			return $this->deny( self::REASON_NO_PRINCIPAL );
		}
		if ( ! $principal->isActive() ) {
			return $this->deny( self::REASON_PRINCIPAL_INACTIVE );
		}
		if ( ! $this->repository->isAuthorized( $userId, $principal->id() ) ) {
			return $this->deny( self::REASON_NOT_AUTHORIZED );
		}
		if ( $principal->isProviderVendor() && ! $principal->isValidForAccess() ) {
			$reason = Principal::PROVIDER_STATE_INVALID === $principal->providerState()
				? self::REASON_PROVIDER_INVALID
				: self::REASON_PROVIDER_UNAVAILABLE;

			return $this->deny( $reason, $principal );
		}

		return [ 'ok' => true, 'principal' => $principal, 'reason' => '' ];
	}

	/**
	 * Context payload for the switcher/selected-operation path.
	 *
	 * @param int    $userId
	 * @param string $principalKey
	 * @return array{ok: bool, principal: array<string, mixed>|null, reason: string}
	 */
	public function context( $userId, $principalKey ) {
		$decision = $this->authorize( $userId, $principalKey );
		if ( ! $decision['ok'] || ! $decision['principal'] instanceof Principal ) {
			return [ 'ok' => false, 'principal' => null, 'reason' => $decision['reason'] ];
		}

		return [
			'ok'        => true,
			'principal' => array_merge(
				$decision['principal']->toArray(),
				[ 'authorized_operations' => $this->operationsFor( $decision['principal'] ) ]
			),
			'reason'    => '',
		];
	}

	/**
	 * @param Principal $principal
	 * @return string[]
	 */
	public function operationsFor( Principal $principal ) {
		$operations = [ 'context', 'associate' ];
		if ( $principal->isProviderVendor() ) {
			$operations[] = 'revalidate';
		}

		return $operations;
	}

	/**
	 * Grant a specific Administrator explicit access to one Principal.
	 *
	 * @param int    $actorId
	 * @param string $principalKey
	 * @param int    $targetUserId
	 * @param string $reason
	 * @return array{ok: bool, reason: string}
	 */
	public function grant( $actorId, $principalKey, $targetUserId, $reason = '' ) {
		$actorId      = (int) $actorId;
		$targetUserId = (int) $targetUserId;
		$decision     = $this->authorize( $actorId, $principalKey );
		if ( ! $decision['ok'] || ! $decision['principal'] instanceof Principal ) {
			return [ 'ok' => false, 'reason' => $decision['reason'] ];
		}
		if ( $targetUserId < 1 ) {
			return [ 'ok' => false, 'reason' => self::REASON_INVALID_INPUT ];
		}
		if ( ! $this->isAdministrator( $targetUserId ) ) {
			return [ 'ok' => false, 'reason' => self::REASON_TARGET_NOT_ADMIN ];
		}

		$ok = $this->repository->grantAdmin(
			$decision['principal']->id(),
			$targetUserId,
			$actorId,
			'' !== (string) $reason ? (string) $reason : 'explicit_grant'
		);
		if ( ! $ok ) {
			return [ 'ok' => false, 'reason' => self::REASON_INVALID_INPUT ];
		}

		$this->repository->audit(
			$decision['principal']->id(),
			$actorId,
			'admin.granted',
			[ 'target_user' => $targetUserId, 'reason' => (string) $reason ]
		);

		return [ 'ok' => true, 'reason' => '' ];
	}

	/**
	 * Revoke one Administrator's access to one Principal. Revocation is
	 * immediate for new requests because authorization is read per request.
	 *
	 * @param int    $actorId
	 * @param string $principalKey
	 * @param int    $targetUserId
	 * @param string $reason
	 * @return array{ok: bool, reason: string}
	 */
	public function revoke( $actorId, $principalKey, $targetUserId, $reason = '' ) {
		$actorId      = (int) $actorId;
		$targetUserId = (int) $targetUserId;
		$decision     = $this->authorize( $actorId, $principalKey );
		if ( ! $decision['ok'] || ! $decision['principal'] instanceof Principal ) {
			return [ 'ok' => false, 'reason' => $decision['reason'] ];
		}
		if ( $targetUserId < 1 ) {
			return [ 'ok' => false, 'reason' => self::REASON_INVALID_INPUT ];
		}

		$ok = $this->repository->revokeAdmin(
			$decision['principal']->id(),
			$targetUserId,
			$actorId,
			'' !== (string) $reason ? (string) $reason : 'explicit_revoke'
		);
		if ( ! $ok ) {
			return [ 'ok' => false, 'reason' => self::REASON_INVALID_INPUT ];
		}

		$this->repository->audit(
			$decision['principal']->id(),
			$actorId,
			'admin.revoked',
			[ 'target_user' => $targetUserId, 'reason' => (string) $reason ]
		);

		return [ 'ok' => true, 'reason' => '' ];
	}

	/**
	 * Controlled, explicit first-administrator bootstrap. Only succeeds
	 * while the Principal has zero active associations, so it cannot be
	 * used to take over an already-managed Principal. The action is
	 * audited (P-04/P-05 recovery path).
	 *
	 * @param int    $userId
	 * @param string $principalKey
	 * @return array{ok: bool, reason: string}
	 */
	public function claim( $userId, $principalKey ) {
		$userId   = (int) $userId;
		$decision = $this->authorizeUnassociated( $principalKey );
		if ( ! $decision['ok'] || ! $decision['principal'] instanceof Principal ) {
			return [ 'ok' => false, 'reason' => $decision['reason'] ];
		}
		if ( $userId < 1 || ! $this->isAdministrator( $userId ) ) {
			return [ 'ok' => false, 'reason' => self::REASON_TARGET_NOT_ADMIN ];
		}
		if ( $this->repository->activeAssociationCount( $decision['principal']->id() ) > 0 ) {
			return [ 'ok' => false, 'reason' => self::REASON_ALREADY_CLAIMED ];
		}

		$ok = $this->repository->grantAdmin(
			$decision['principal']->id(),
			$userId,
			$userId,
			'installation_bootstrap_claim'
		);
		if ( ! $ok ) {
			return [ 'ok' => false, 'reason' => self::REASON_INVALID_INPUT ];
		}

		$this->repository->audit(
			$decision['principal']->id(),
			$userId,
			'admin.claimed',
			[ 'target_user' => $userId ]
		);

		return [ 'ok' => true, 'reason' => '' ];
	}

	/**
	 * @param string $principalKey
	 * @return array{ok: bool, principal: Principal|null, reason: string}
	 */
	private function authorizeUnassociated( $principalKey ) {
		$principalKey = is_string( $principalKey ) ? trim( $principalKey ) : '';
		if ( '' === $principalKey ) {
			return $this->deny( self::REASON_INVALID_INPUT );
		}
		$principal = $this->repository->findByKey( $principalKey );
		if ( null === $principal ) {
			return $this->deny( self::REASON_NO_PRINCIPAL );
		}
		if ( ! $principal->isActive() ) {
			return $this->deny( self::REASON_PRINCIPAL_INACTIVE, $principal );
		}

		return [ 'ok' => true, 'principal' => $principal, 'reason' => '' ];
	}

	/**
	 * @param int $userId
	 * @return bool
	 */
	private function isAdministrator( $userId ) {
		if ( ! function_exists( 'user_can' ) ) {
			return (int) $userId > 0;
		}

		return (bool) user_can( (int) $userId, 'manage_options' );
	}

	/**
	 * @param string         $reason
	 * @param Principal|null $principal
	 * @return array{ok: bool, principal: Principal|null, reason: string}
	 */
	private function deny( $reason, Principal $principal = null ) {
		return [ 'ok' => false, 'principal' => $principal, 'reason' => (string) $reason ];
	}
}
