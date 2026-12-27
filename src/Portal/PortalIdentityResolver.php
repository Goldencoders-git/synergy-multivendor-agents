<?php
/**
 * Portal identity resolution (Phase 8.2; P8-D7/P8-D9).
 *
 * WHO is the caller? The answer comes from plugin records only:
 *   - Representative: the WordPress role `representative`;
 *   - Marketer: an ACTIVE `sma_marketer_profile` enrollment.
 *
 * The following are explicitly NOT identity proof (C.2): `synergyAgent`,
 * `manage_options`, a Dokan `seller` role, or provider presence.
 *
 * Non-audiences (P8-D7 §A.2):
 *   - System Administrator (any holder of manage_options) → null;
 *   - Vendor / Dokan seller → null;
 *   - Client / plain user / guest → null.
 *
 * A user who is both a Representative and an active Marketer resolves as
 * a Representative: the role is the stronger, explicit profile and this
 * avoids inventing a dual-role UX the owner has not approved. The
 * precedence is recorded in the implementation report.
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Principal\PrincipalManagerService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PortalIdentityResolver {

	const ROLE_REPRESENTATIVE = 'representative';
	const ROLE_MARKETER       = 'marketer';
	const ROLE_AFFILIATE      = 'affiliate';
	const ROLE_PRINCIPAL      = 'principal';

	/**
	 * @var CommercialGateway
	 */
	private $gateway;

	/**
	 * @var PrincipalManagerService
	 */
	private $managers;

	/**
	 * @param CommercialGateway|null            $gateway  Gateway.
	 * @param PrincipalManagerService|null      $managers Durable manager binding store.
	 */
	public function __construct( $gateway = null, PrincipalManagerService $managers = null ) {
		$this->gateway  = $gateway instanceof CommercialGateway ? $gateway : new CommercialGateway();
		$this->managers = $managers instanceof PrincipalManagerService
			? $managers
			: new PrincipalManagerService();
	}

	/**
	 * Resolve the portal identity for a user.
	 *
	 * @param int $userId
	 * @return array{role: string, userId: int, profile: array<string, mixed>|null}|null
	 */
	public function resolve( $userId ) {
		$userId = (int) $userId;
		if ( $userId < 1 || ! $this->gateway->userExists( $userId ) ) {
			return null;
		}

		// Administrators use wp-admin; they are never portal users, even
		// when they also hold the representative role or synergyAgent.
		if ( $this->gateway->userCan( $userId, 'manage_options' ) ) {
			return null;
		}

		// Durable Principal / Business Manager binding. This is an explicit
		// stored association, never a WordPress role or a request value.
		$principal_keys = $this->managers->principalKeysForUser( $userId );
		if ( ! empty( $principal_keys ) ) {
			return [
				'role'    => self::ROLE_PRINCIPAL,
				'userId'  => $userId,
				'profile' => [ 'principal_keys' => array_values( $principal_keys ) ],
			];
		}

		if ( $this->gateway->isRepresentative( $userId ) ) {
			return [
				'role'    => self::ROLE_REPRESENTATIVE,
				'userId'  => $userId,
				'profile' => null,
			];
		}

		$profile = $this->gateway->enrollmentProfile( $userId, CommercialGateway::META_MARKETER );
		if ( is_array( $profile )
			&& isset( $profile['status'] )
			&& AgreementVocabulary::ENROLLMENT_ACTIVE === (string) $profile['status'] ) {
			return [
				'role'    => self::ROLE_MARKETER,
				'userId'  => $userId,
				'profile' => $profile,
			];
		}

		$affiliate = $this->gateway->enrollmentProfile( $userId, CommercialGateway::META_AFFILIATE );
		if ( is_array( $affiliate )
			&& isset( $affiliate['status'] )
			&& AgreementVocabulary::ENROLLMENT_ACTIVE === (string) $affiliate['status'] ) {
			return [
				'role'    => self::ROLE_AFFILIATE,
				'userId'  => $userId,
				'profile' => $affiliate,
			];
		}

		return null;
	}
}
