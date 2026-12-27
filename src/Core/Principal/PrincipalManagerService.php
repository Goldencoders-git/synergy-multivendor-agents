<?php
/**
 * Principal / Business Manager binding service (gap-closure mission).
 *
 * A Business Manager is a NON-administrator WordPress user who is
 * explicitly bound to ONE or more durable Principal records. The binding
 * is stored in its own option (`sma_principal_managers`) and is the ONLY
 * source of the `principal` portal identity:
 *
 *   - it is never inferred from a WordPress role, a request parameter, a
 *     Representative record or an administrator association;
 *   - every binding and revocation is audited;
 *   - a Principal Manager binding is refused for administrators (the
 *     administrator uses the unified administration app, not the portal);
 *   - a user with no active binding resolves to no principal identity;
 *   - a user with more than one active binding is ambiguous and is
 *     denied by the resolver (no arbitrary selection).
 *
 * The class is pure (option storage + arrays) so it is unit-testable
 * without WordPress.
 *
 * @package SMA\Core\Principal
 */

namespace SMA\Core\Principal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PrincipalManagerService {

	const OPTION = 'sma_principal_managers';

	const STATUS_ACTIVE  = 'active';
	const STATUS_REVOKED = 'revoked';

	const REASON_INVALID_INPUT    = 'invalid_input';
	const REASON_NO_PRINCIPAL     = 'no_principal';
	const REASON_PRINCIPAL_INACTIVE = 'principal_inactive';
	const REASON_NO_USER          = 'no_user';
	const REASON_MANAGER_IS_ADMIN = 'manager_is_admin';
	const REASON_ALREADY_BOUND    = 'already_bound';
	const REASON_NOT_BOUND        = 'not_bound';

	/** @var PrincipalRepositoryInterface */
	private $repository;

	/**
	 * @param PrincipalRepositoryInterface|null $repository Persisted Principal store.
	 */
	public function __construct( PrincipalRepositoryInterface $repository = null ) {
		$this->repository = $repository instanceof PrincipalRepositoryInterface
			? $repository
			: new WpPrincipalRepository();
	}

	/**
	 * Normalized stored map: principal_key => user_id => row.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public function store() {
		$raw = function_exists( 'get_option' ) ? get_option( self::OPTION, [] ) : [];
		if ( ! is_array( $raw ) ) {
			return [];
		}

		$out = [];
		foreach ( $raw as $principal_key => $users ) {
			if ( ! is_string( $principal_key ) || '' === $principal_key || ! is_array( $users ) ) {
				continue;
			}
			foreach ( $users as $user_id => $row ) {
				$user_id = (int) $user_id;
				if ( $user_id < 1 || ! is_array( $row ) ) {
					continue;
				}
				$status = isset( $row['status'] ) && self::STATUS_REVOKED === (string) $row['status']
					? self::STATUS_REVOKED
					: self::STATUS_ACTIVE;
				$out[ $principal_key ][ $user_id ] = [
					'status'     => $status,
					'granted_by' => isset( $row['granted_by'] ) ? (int) $row['granted_by'] : 0,
					'granted_at' => isset( $row['granted_at'] ) ? (string) $row['granted_at'] : '',
					'revoked_by' => isset( $row['revoked_by'] ) ? (int) $row['revoked_by'] : 0,
					'revoked_at' => isset( $row['revoked_at'] ) ? (string) $row['revoked_at'] : '',
					'reason'     => isset( $row['reason'] ) ? (string) $row['reason'] : '',
				];
			}
		}

		return $out;
	}

	/**
	 * Persist the map. Missing storage fails closed (returns false).
	 *
	 * @param array<string, array<int, array<string, mixed>>> $map Map.
	 * @return bool
	 */
	private function save( array $map ) {
		if ( ! function_exists( 'update_option' ) ) {
			return false;
		}

		return (bool) update_option( self::OPTION, $map, false );
	}

	/**
	 * Bind one non-administrator user to one active Principal.
	 *
	 * @param string $principal_key Principal key.
	 * @param int    $user_id       Target user id.
	 * @param int    $actor_id      Acting administrator id.
	 * @param string $reason        Audit reason.
	 * @return array{ok: bool, reason: string}
	 */
	public function assign( $principal_key, $user_id, $actor_id, $reason = '' ) {
		$principal_key = is_string( $principal_key ) ? trim( $principal_key ) : '';
		$user_id       = (int) $user_id;
		$actor_id      = (int) $actor_id;

		if ( '' === $principal_key || $user_id < 1 ) {
			return $this->deny( self::REASON_INVALID_INPUT );
		}

		$principal = $this->repository->findByKey( $principal_key );
		if ( null === $principal ) {
			return $this->deny( self::REASON_NO_PRINCIPAL );
		}
		if ( ! $principal->isActive() ) {
			return $this->deny( self::REASON_PRINCIPAL_INACTIVE );
		}

		if ( ! $this->userExists( $user_id ) ) {
			return $this->deny( self::REASON_NO_USER );
		}
		if ( $this->isAdministrator( $user_id ) ) {
			return $this->deny( self::REASON_MANAGER_IS_ADMIN );
		}

		$map = $this->store();
		if ( isset( $map[ $principal_key ][ $user_id ] )
			&& self::STATUS_ACTIVE === $map[ $principal_key ][ $user_id ]['status'] ) {
			return $this->deny( self::REASON_ALREADY_BOUND );
		}

		$map[ $principal_key ][ $user_id ] = [
			'status'     => self::STATUS_ACTIVE,
			'granted_by' => $actor_id,
			'granted_at' => gmdate( 'Y-m-d H:i:s' ),
			'revoked_by' => 0,
			'revoked_at' => '',
			'reason'     => $this->sanitize_text( $reason ),
		];

		if ( ! $this->save( $map ) ) {
			return $this->deny( self::REASON_INVALID_INPUT );
		}

		$this->audit( $principal, $actor_id, 'manager.assigned', [
			'target_user' => $user_id,
			'reason'      => $this->sanitize_text( $reason ),
		] );

		return [ 'ok' => true, 'reason' => '' ];
	}

	/**
	 * Revoke one active binding. Revocation is immediate for new requests
	 * because resolution reads the store per request.
	 *
	 * @param string $principal_key Principal key.
	 * @param int    $user_id       Target user id.
	 * @param int    $actor_id      Acting administrator id.
	 * @param string $reason        Audit reason.
	 * @return array{ok: bool, reason: string}
	 */
	public function revoke( $principal_key, $user_id, $actor_id, $reason = '' ) {
		$principal_key = is_string( $principal_key ) ? trim( $principal_key ) : '';
		$user_id       = (int) $user_id;
		$actor_id      = (int) $actor_id;

		if ( '' === $principal_key || $user_id < 1 ) {
			return $this->deny( self::REASON_INVALID_INPUT );
		}

		$map = $this->store();
		if ( ! isset( $map[ $principal_key ][ $user_id ] )
			|| self::STATUS_ACTIVE !== $map[ $principal_key ][ $user_id ]['status'] ) {
			return $this->deny( self::REASON_NOT_BOUND );
		}

		$map[ $principal_key ][ $user_id ]['status']     = self::STATUS_REVOKED;
		$map[ $principal_key ][ $user_id ]['revoked_by'] = $actor_id;
		$map[ $principal_key ][ $user_id ]['revoked_at'] = gmdate( 'Y-m-d H:i:s' );
		$map[ $principal_key ][ $user_id ]['reason']     = $this->sanitize_text( $reason );

		if ( ! $this->save( $map ) ) {
			return $this->deny( self::REASON_INVALID_INPUT );
		}

		$principal = $this->repository->findByKey( $principal_key );
		if ( $principal instanceof Principal ) {
			$this->audit( $principal, $actor_id, 'manager.revoked', [
				'target_user' => $user_id,
				'reason'      => $this->sanitize_text( $reason ),
			] );
		}

		return [ 'ok' => true, 'reason' => '' ];
	}

	/**
	 * Active managers for one Principal (with display data when available).
	 *
	 * @param string $principal_key Principal key.
	 * @return array<int, array<string, mixed>>
	 */
	public function managersFor( $principal_key ) {
		$principal_key = is_string( $principal_key ) ? trim( $principal_key ) : '';
		$map           = $this->store();
		$rows          = [];
		if ( '' === $principal_key || ! isset( $map[ $principal_key ] ) ) {
			return $rows;
		}
		foreach ( $map[ $principal_key ] as $user_id => $row ) {
			if ( self::STATUS_ACTIVE !== $row['status'] ) {
				continue;
			}
			$user = $this->userData( (int) $user_id );
			$rows[] = [
				'user_id'      => (int) $user_id,
				'user_login'   => $user['user_login'],
				'display_name' => $user['display_name'],
				'granted_by'   => (int) $row['granted_by'],
				'granted_at'   => (string) $row['granted_at'],
				'reason'       => (string) $row['reason'],
			];
		}

		return $rows;
	}

	/**
	 * Active Principal keys for one user. Empty means no manager identity.
	 * More than one means ambiguous (the resolver fails closed).
	 *
	 * @param int $user_id User id.
	 * @return string[]
	 */
	public function principalKeysForUser( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id < 1 ) {
			return [];
		}

		$keys = [];
		foreach ( $this->store() as $principal_key => $users ) {
			if ( isset( $users[ $user_id ] ) && self::STATUS_ACTIVE === $users[ $user_id ]['status'] ) {
				$keys[] = (string) $principal_key;
			}
		}
		sort( $keys );

		return $keys;
	}

	/**
	 * @param bool $active_only Active bindings only.
	 * @return array<int, array<string, mixed>>
	 */
	public function all( $active_only = true ) {
		$rows = [];
		foreach ( $this->store() as $principal_key => $users ) {
			foreach ( $users as $user_id => $row ) {
				if ( $active_only && self::STATUS_ACTIVE !== $row['status'] ) {
					continue;
				}
				$user   = $this->userData( (int) $user_id );
				$rows[] = [
					'principal_key' => (string) $principal_key,
					'user_id'       => (int) $user_id,
					'user_login'    => $user['user_login'],
					'display_name'  => $user['display_name'],
					'status'        => (string) $row['status'],
					'granted_by'    => (int) $row['granted_by'],
					'granted_at'    => (string) $row['granted_at'],
					'reason'        => (string) $row['reason'],
				];
			}
		}

		return $rows;
	}

	/**
	 * @param int $user_id User id.
	 * @return bool
	 */
	private function userExists( $user_id ) {
		if ( function_exists( 'get_userdata' ) ) {
			return (bool) get_userdata( (int) $user_id );
		}

		return (int) $user_id > 0;
	}

	/**
	 * Administrators never receive a manager binding.
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	private function isAdministrator( $user_id ) {
		if ( function_exists( 'user_can' ) ) {
			return (bool) user_can( (int) $user_id, 'manage_options' );
		}

		return false;
	}

	/**
	 * @param int $user_id User id.
	 * @return array{user_login: string, display_name: string}
	 */
	private function userData( $user_id ) {
		if ( ! function_exists( 'get_userdata' ) ) {
			return [ 'user_login' => '', 'display_name' => '' ];
		}
		$user = get_userdata( (int) $user_id );
		if ( ! is_object( $user ) ) {
			return [ 'user_login' => '', 'display_name' => '' ];
		}

		return [
			'user_login'   => isset( $user->user_login ) && is_string( $user->user_login ) ? $user->user_login : '',
			'display_name' => isset( $user->display_name ) && is_string( $user->display_name ) ? $user->display_name : '',
		];
	}

	/**
	 * @param Principal $principal Principal.
	 * @param int       $actor_id  Actor.
	 * @param string    $action    Action.
	 * @param array     $detail    Detail.
	 * @return void
	 */
	private function audit( Principal $principal, $actor_id, $action, array $detail ) {
		try {
			$this->repository->audit( $principal->id(), (int) $actor_id, (string) $action, $detail );
		} catch ( \Throwable $error ) {
			unset( $error );
		}
	}

	/**
	 * @param string $value Reason.
	 * @return string
	 */
	private function sanitize_text( $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( function_exists( 'sanitize_text_field' ) ) {
			$value = (string) sanitize_text_field( $value );
		}

		return substr( $value, 0, 191 );
	}

	/**
	 * @param string $reason Reason.
	 * @return array{ok: bool, reason: string}
	 */
	private function deny( $reason ) {
		return [ 'ok' => false, 'reason' => (string) $reason ];
	}
}
