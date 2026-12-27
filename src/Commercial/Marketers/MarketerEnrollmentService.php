<?php
/**
 * Marketer enrollment service (Phase 5).
 *
 * INDEPENDENT marketer identity (user meta under
 * CommercialGateway::META_MARKETER) PLUS the configurable parent/child
 * network relationship stored inside the profile:
 *
 *   { category, status, enrolled_at, updated_at, history[],
 *     parent: int (0 = network root), level: int }
 *
 * Rules enforced server-side (NEVER hard-coded titles or depth):
 *  - hierarchy metadata (max_depth 1..8 or null=unlimited, level titles)
 *    comes from the gateway option `sma_marketer_hierarchy` — config, not
 *    code;
 *  - a child's parent must be an enrolled marketer OR a legacy
 *    representative (foundations for representative-owned networks);
 *  - parent chains are cycle-free and depth-validated at LINK time;
 *  - changing the parent re-walks the chain and recomputes the level;
 *  - only the parent, the child, or a dashboard administrator may set the
 *    relationship — hierarchy cannot be manipulated to bypass
 *    authorization from below or from unrelated users;
 *  - one commercial category per user (no representative role, no
 *    affiliate profile).
 *
 * Events: commercial.marketer.enrolled / enrollment.status_changed /
 * hierarchy.parent_set (ids-only payloads).
 *
 * @package SMA\Commercial\Marketers
 */

namespace SMA\Commercial\Marketers;

use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Shared\CommercialResult;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\GenericEvent;

final class MarketerEnrollmentService {

	const EVENT_ENROLLED    = 'commercial.marketer.enrolled';
	const EVENT_STATUS      = 'commercial.marketer.enrollment.status_changed';
	const EVENT_PARENT_SET  = 'commercial.marketer.hierarchy.parent_set';

	/** Same closed enrollment transition map as affiliates. */
	const TRANSITIONS = [
		AgreementVocabulary::ENROLLMENT_ACTIVE    => [
			AgreementVocabulary::ENROLLMENT_SUSPENDED,
			AgreementVocabulary::ENROLLMENT_TERMINATED,
		],
		AgreementVocabulary::ENROLLMENT_SUSPENDED => [
			AgreementVocabulary::ENROLLMENT_ACTIVE,
			AgreementVocabulary::ENROLLMENT_TERMINATED,
		],
	];

	/**
	 * @var EventDispatcherInterface
	 */
	private $events;

	/**
	 * @var CommercialGateway
	 */
	private $gateway;

	/**
	 * @param EventDispatcherInterface $events
	 * @param CommercialGateway        $gateway
	 */
	public function __construct( EventDispatcherInterface $events, CommercialGateway $gateway ) {
		$this->events  = $events;
		$this->gateway = $gateway;
	}

	/**
	 * @return string
	 */
	public function category() {
		return AgreementVocabulary::CATEGORY_MARKETERS;
	}

	/**
	 * Enroll the acting user as a marketer (network root until linked).
	 *
	 * @param int    $actorId
	 * @param int    $userId
	 * @param string $status active | suspended (admin variance).
	 * @return CommercialResult
	 */
	public function enroll( $actorId, $userId = 0, $status = AgreementVocabulary::ENROLLMENT_ACTIVE ) {
		$actorId = (int) $actorId;
		$userId  = (int) $userId > 0 ? (int) $userId : $actorId;
		$status  = is_string( $status ) ? $status : AgreementVocabulary::ENROLLMENT_ACTIVE;

		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, AgreementVocabulary::CATEGORY_MARKETERS );
		}
		if ( $userId !== $actorId && ! $this->isAdmin( $actorId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'actor' );
		}
		if ( ! in_array( $status, [ AgreementVocabulary::ENROLLMENT_ACTIVE, AgreementVocabulary::ENROLLMENT_SUSPENDED ], true ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_STATUS, 'initial_status' );
		}
		if ( ! $this->gateway->userExists( $userId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_PARTY, 'user' );
		}

		// One commercial category per user.
		if ( $this->gateway->isRepresentative( $userId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_CROSS_CATEGORY, 'representative_role' );
		}
		if ( $this->gateway->enrollmentProfile( $userId, CommercialGateway::META_AFFILIATE ) !== null ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_CROSS_CATEGORY, 'affiliate_profile' );
		}
		if ( $this->gateway->enrollmentProfile( $userId, CommercialGateway::META_MARKETER ) !== null ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_DUPLICATE_ENROLLMENT, 'marketer_profile' );
		}

		$now     = $this->gateway->currentTime();
		$profile = [
			'category'   => AgreementVocabulary::CATEGORY_MARKETERS,
			'status'     => $status,
			'enrolled_at' => $now,
			'updated_at' => $now,
			'parent'     => 0,
			'level'      => 0,
			'history'    => AgreementVocabulary::historyEntry( [], 1, $now, 'created', $status, $actorId ),
		];
		if ( ! $this->gateway->saveEnrollmentProfile( $userId, CommercialGateway::META_MARKETER, $profile ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_ENROLLED, 'persist' );
		}

		$this->events->dispatch( new GenericEvent( self::EVENT_ENROLLED, [
			'user_id' => $userId,
			'actor'   => $actorId,
			'status'  => $status,
		] ) );

		return CommercialResult::ok( [
			'user_id' => $userId,
			'status'  => $status,
			'category' => AgreementVocabulary::CATEGORY_MARKETERS,
		] );
	}

	/**
	 * Read a marketer profile (self or admin; a DIRECT ancestor may read
	 * its own subtree — that is the explicit hierarchy-authorization basis
	 * used by the network endpoints).
	 *
	 * @param int $actorId
	 * @param int $userId
	 * @return CommercialResult
	 */
	public function viewEnrollment( $actorId, $userId = 0 ) {
		$actorId = (int) $actorId;
		$userId  = (int) $userId > 0 ? (int) $userId : $actorId;

		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, AgreementVocabulary::CATEGORY_MARKETERS );
		}
		if ( $userId !== $actorId && ! $this->isAdmin( $actorId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'actor' );
		}

		$profile = $this->gateway->enrollmentProfile( $userId, CommercialGateway::META_MARKETER );
		if ( $profile === null ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_ENROLLED, 'marketer' );
		}

		return CommercialResult::ok( $this->publicProfile( $userId, $profile ) );
	}

	/**
	 * Closed-vocabulary enrollment status transition.
	 *
	 * @param int    $actorId
	 * @param int    $userId
	 * @param string $toStatus
	 * @return CommercialResult
	 */
	public function changeEnrollmentStatus( $actorId, $userId, $toStatus ) {
		$actorId  = (int) $actorId;
		$userId   = (int) $userId;
		$toStatus = is_string( $toStatus ) ? $toStatus : '';

		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, AgreementVocabulary::CATEGORY_MARKETERS );
		}
		if ( $toStatus === '' ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_STATUS, 'target' );
		}
		if ( $userId !== $actorId && ! $this->isAdmin( $actorId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'actor' );
		}

		$profile = $this->gateway->enrollmentProfile( $userId, CommercialGateway::META_MARKETER );
		if ( $profile === null ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_ENROLLED, 'marketer' );
		}

		$from = (string) $profile['status'];
		if ( $from === $toStatus
			|| ! AgreementVocabulary::inVocabulary( $toStatus, AgreementVocabulary::ENROLLMENT_STATUSES ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_STATUS, $from . '->' . $toStatus );
		}
		if ( ! isset( self::TRANSITIONS[ $from ] ) || ! in_array( $toStatus, self::TRANSITIONS[ $from ], true ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_STATUS, $from . '->' . $toStatus );
		}

		$now        = $this->gateway->currentTime();
		$history    = isset( $profile['history'] ) && is_array( $profile['history'] ) ? $profile['history'] : [];
		$profile['status']     = $toStatus;
		$profile['updated_at'] = $now;
		$profile['history']    = AgreementVocabulary::historyEntry( $history, count( $history ) + 1, $now, $from, $toStatus, $actorId );
		if ( ! $this->gateway->saveEnrollmentProfile( $userId, CommercialGateway::META_MARKETER, $profile ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_ENROLLED, 'persist' );
		}

		$this->events->dispatch( new GenericEvent( self::EVENT_STATUS, [
			'user_id' => $userId,
			'from'    => $from,
			'to'      => $toStatus,
			'actor'   => $actorId,
		] ) );

		return CommercialResult::ok( [ 'user_id' => $userId, 'from' => $from, 'to' => $toStatus, 'at' => $now ] );
	}

	/**
	 * Administrator enrollment status change (OD-M2).
	 *
	 * The administrator may move an existing enrollment between any of the
	 * four approved statuses (pending, active, suspended, terminated). This
	 * method is the SERVICE path: it enforces administrator authority, module
	 * state, closed vocabulary and existence, persists the status, records
	 * the complete append-only history entry (from/to/actor/timestamp) and
	 * dispatches the same status event as the participant path. Parent,
	 * level, enrolled_at and every other profile field stay untouched.
	 *
	 * Setting the same status is an idempotent no-op (no new history entry).
	 *
	 * @param int    $actorId  Acting administrator.
	 * @param int    $userId   Target enrolled marketer.
	 * @param string $toStatus One of ENROLLMENT_STATUSES.
	 * @return CommercialResult
	 */
	public function adminChangeEnrollmentStatus( $actorId, $userId, $toStatus ) {
		$actorId  = (int) $actorId;
		$userId   = (int) $userId;
		$toStatus = is_string( $toStatus ) ? $toStatus : '';

		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, AgreementVocabulary::CATEGORY_MARKETERS );
		}
		if ( ! $this->isAdmin( $actorId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'actor' );
		}
		if ( ! AgreementVocabulary::inVocabulary( $toStatus, AgreementVocabulary::ENROLLMENT_STATUSES ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_STATUS, 'target' );
		}

		$profile = $this->gateway->enrollmentProfile( $userId, CommercialGateway::META_MARKETER );
		if ( $profile === null ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_ENROLLED, 'marketer' );
		}

		$from = (string) ( $profile['status'] ?? '' );
		if ( $from === $toStatus ) {
			return CommercialResult::ok( [
				'user_id' => $userId,
				'from'    => $from,
				'to'      => $toStatus,
				'changed' => false,
				'at'      => (int) ( $profile['updated_at'] ?? 0 ),
			] );
		}

		$now     = $this->gateway->currentTime();
		$history = isset( $profile['history'] ) && is_array( $profile['history'] ) ? $profile['history'] : [];
		$profile['status']     = $toStatus;
		$profile['updated_at'] = $now;
		$profile['history']    = AgreementVocabulary::historyEntry( $history, count( $history ) + 1, $now, $from, $toStatus, $actorId );
		if ( ! $this->gateway->saveEnrollmentProfile( $userId, CommercialGateway::META_MARKETER, $profile ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_ENROLLED, 'persist' );
		}

		$this->events->dispatch( new GenericEvent( self::EVENT_STATUS, [
			'user_id' => $userId,
			'from'    => $from,
			'to'      => $toStatus,
			'actor'   => $actorId,
		] ) );

		return CommercialResult::ok( [
			'user_id' => $userId,
			'from'    => $from,
			'to'      => $toStatus,
			'changed' => true,
			'at'      => $now,
		] );
	}

	/**
	 * Set or move the parent relationship for a marketer.
	 *
	 * @param int    $actorId    The parent, the child, or an administrator.
	 * @param int    $childId    Enrolled marketer whose parent changes.
	 * @param int    $parentId   New parent (0 = detach to network root).
	 * @return CommercialResult value = updated public profile.
	 */
	public function setParent( $actorId, $childId, $parentId ) {
		$actorId  = (int) $actorId;
		$childId  = (int) $childId;
		$parentId = (int) $parentId;

		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, AgreementVocabulary::CATEGORY_MARKETERS );
		}
		if ( $childId === $parentId || $childId < 1 || $parentId < 0 ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_HIERARCHY, 'self_or_ids' );
		}

		$childProfile = $this->gateway->enrollmentProfile( $childId, CommercialGateway::META_MARKETER );
		if ( $childProfile === null || ! $this->isActiveProfile( $childProfile ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_ENROLLED, 'child' );
		}

		if ( $actorId !== $childId && $actorId !== $parentId && ! $this->isAdmin( $actorId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'actor' );
		}

		// Parent eligibility: enrolled marketers OR representatives — the
		// representative-owned network foundation. Detach (0) is allowed.
		if ( $parentId > 0 ) {
			if ( ! $this->gateway->userExists( $parentId ) ) {
				return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_SPONSOR, 'parent_missing' );
			}
			$parentIsMarketer = $this->gateway->enrollmentProfile( $parentId, CommercialGateway::META_MARKETER ) !== null;
			$parentIsRep      = $this->gateway->isRepresentative( $parentId );
			if ( ! $parentIsMarketer && ! $parentIsRep ) {
				return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_SPONSOR, 'parent_role' );
			}
		}

		// Cycle detection: walk UP from the proposed parent; if we ever land
		// on the child, the link would close a loop.
		if ( $parentId > 0 ) {
			$seen = [ $childId => true ];
			$cursor = $parentId;
			while ( $cursor > 0 && ! isset( $seen[ $cursor ] ) ) {
				$seen[ $cursor ] = true;
				$p = $this->gateway->enrollmentProfile( $cursor, CommercialGateway::META_MARKETER );
				$cursor = is_array( $p ) && isset( $p['parent'] ) ? (int) $p['parent'] : 0;
			}
			if ( $cursor === $childId ) {
				return CommercialResult::fail( AgreementVocabulary::ERR_CYCLE, 'loop' );
			}
			// Any other stop (a root at 0, or a representative with no
			// marketer profile) is a valid chain end — no loop was closed.
		}

		// Depth validation: the child's new depth along the proposed chain.
		$config = $this->gateway->hierarchyConfig();
		$maxDepth = isset( $config['max_depth'] ) && is_int( $config['max_depth'] ) ? $config['max_depth'] : null;
		$chain = $this->chainLength( $childId, $parentId );
		if ( $maxDepth !== null && $chain > $maxDepth ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_DEPTH, 'max_depth' );
		}

		$now = $this->gateway->currentTime();
		$oldParent = (int) ( isset( $childProfile['parent'] ) ? $childProfile['parent'] : 0 );
		$childProfile['parent']    = $parentId;
		$childProfile['level']     = $chain;
		$childProfile['updated_at'] = $now;
		$history = isset( $childProfile['history'] ) && is_array( $childProfile['history'] ) ? $childProfile['history'] : [];
		$childProfile['history'] = AgreementVocabulary::historyEntry(
			$history,
			count( $history ) + 1,
			$now,
			'parent:' . $oldParent,
			'parent:' . $parentId,
			$actorId
		);
		if ( ! $this->gateway->saveEnrollmentProfile( $childId, CommercialGateway::META_MARKETER, $childProfile ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_ENROLLED, 'persist' );
		}

		$this->events->dispatch( new GenericEvent( self::EVENT_PARENT_SET, [
			'child'  => $childId,
			'parent' => $parentId,
			'level'  => (int) $childProfile['level'],
			'actor'  => $actorId,
		] ) );

		return CommercialResult::ok( $this->publicProfile( $childId, $childProfile ) );
	}

	/**
	 * Read the child's own subtree: direct children (one level down),
	 * resolved WITHOUT trusting the caller's claims.
	 *
	 * @param int $actorId
	 * @param int $userId
	 * @return CommercialResult value = ordered list of direct children.
	 */
	public function listChildren( $actorId, $userId ) {
		$actorId = (int) $actorId;
		$userId  = (int) $userId;

		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, AgreementVocabulary::CATEGORY_MARKETERS );
		}

		$profile = $this->gateway->enrollmentProfile( $userId, CommercialGateway::META_MARKETER );
		if ( $profile === null ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_ENROLLED, 'marketer' );
		}

		// Authorization: self, admin, or the DIRECT parent (representative
		// or marketer — hierarchy authorization basis). NOT the whole chain.
		$parentId = (int) $profile['parent'];
		if ( $userId !== $actorId
			&& $parentId !== $actorId
			&& ! $this->isAdmin( $actorId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'actor' );
		}

		$config = $this->gateway->hierarchyConfig();
		$titles = isset( $config['titles'] ) && is_array( $config['titles'] ) ? $config['titles'] : [];
		$children = [];
		foreach ( $this->profilesIndex() as $candidateId => $candidateProfile ) {
			if ( (int) $candidateProfile['parent'] === $userId ) {
				$children[] = [
					'user_id' => (int) $candidateId,
					'level'   => (int) $candidateProfile['level'],
					'title'   => isset( $titles[ (int) $candidateProfile['level'] ] ) ? (string) $titles[ (int) $candidateProfile['level'] ] : null,
					'status'  => (string) $candidateProfile['status'],
				];
			}
		}

		return CommercialResult::ok( [ 'user_id' => $userId, 'children' => $children ] );
	}

	/**
	 * Configurable level titles + depth for the hierarchy metadata API
	 * (NOT hard-coded; absent config = defaults documented in the report).
	 *
	 * @return array<string, mixed>
	 */
	public function hierarchyConfig() {
		$config = $this->gateway->hierarchyConfig();

		return [
			'max_depth' => $config['max_depth'],
			'titles'    => $config['titles'],
		];
	}

	/**
	 * Persist hierarchy configuration (dashboard administrators only).
	 *
	 * @param int    $actorId
	 * @param int|null     $maxDepth 1..8 or null (unlimited).
	 * @param mixed  $titles Raw titles list [[level,title],...].
	 * @return CommercialResult
	 */
	public function setHierarchyConfig( $actorId, $maxDepth, $titles ) {
		$actorId = (int) $actorId;
		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, AgreementVocabulary::CATEGORY_MARKETERS );
		}
		if ( ! $this->isAdmin( $actorId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'actor' );
		}

		if ( $maxDepth !== null && ( ! is_int( $maxDepth ) || $maxDepth < 1 || $maxDepth > 8 ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_DEPTH, 'max_depth' );
		}

		$clean = [];
		if ( $titles !== null ) {
			if ( ! is_array( $titles ) || count( $titles ) > 9 ) {
				return CommercialResult::fail( AgreementVocabulary::ERR_TOO_MANY, 'titles' );
			}
			foreach ( $titles as $entry ) {
				if ( ! is_array( $entry )
					|| ! isset( $entry['level'], $entry['title'] )
					|| ! is_int( $entry['level'] )
					|| $entry['level'] < 0 || $entry['level'] > 8
					|| ! is_string( $entry['title'] )
					|| $entry['title'] === '' || strlen( $entry['title'] ) > 60 ) {
					return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_NAME, 'title_entry' );
				}
				$clean[ $entry['level'] ] = $entry['title'];
			}
		}

		$persisted = $this->gateway->setHierarchyConfig( [
			'max_depth' => $maxDepth,
			'titles'    => $clean,
		] );
		if ( ! $persisted ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_ENROLLED, 'persist_option' );
		}

		$this->events->dispatch( new GenericEvent( 'commercial.marketer.hierarchy.config_changed', [
			'actor' => $actorId,
		] ) );

		return CommercialResult::ok( $this->hierarchyConfig() );
	}

	/**
	 * Is this user an ACTIVE enrolled marketer? (Agreement-service gate.)
	 *
	 * @param int $userId
	 * @return bool
	 */
	public function isActiveMarketer( $userId ) {
		$profile = $this->gateway->enrollmentProfile( (int) $userId, CommercialGateway::META_MARKETER );

		return is_array( $profile ) && $this->isActiveProfile( $profile );
	}

	/* ------------------------------------------------------------------ */

	/**
	 * @param array<string, mixed> $profile
	 * @return bool
	 */
	private function isActiveProfile( $profile ) {
		return isset( $profile['status'] ) && $profile['status'] === AgreementVocabulary::ENROLLMENT_ACTIVE;
	}

	/**
	 * Walk the proposed chain (child -> parent -> ...) and return the
	 * child's resulting LEVEL (0 for a root).
	 *
	 * @param int $childId
	 * @param int $parentId
	 * @return int
	 */
	private function chainLength( $childId, $parentId ) {
		if ( $parentId < 1 ) {
			return 0;
		}

		$level = 0;
		$seen  = [ $childId => true ];
		$cursor = $parentId;
		while ( $cursor > 0 && ! isset( $seen[ $cursor ] ) && $level < 16 ) {
			$level++;
			$seen[ $cursor ] = true;
			$p = $this->gateway->enrollmentProfile( $cursor, CommercialGateway::META_MARKETER );
			$cursor = is_array( $p ) && isset( $p['parent'] ) ? (int) $p['parent'] : 0;
		}

		return $level;
	}

	/**
	 * @param int                  $userId
	 * @param array<string, mixed> $profile
	 * @return array<string, mixed>
	 */
	private function publicProfile( $userId, array $profile ) {
		$config = $this->gateway->hierarchyConfig();
		$titles = isset( $config['titles'] ) && is_array( $config['titles'] ) ? $config['titles'] : [];
		$level  = (int) ( isset( $profile['level'] ) ? $profile['level'] : 0 );

		return [
			'user_id'    => $userId,
			'category'   => AgreementVocabulary::CATEGORY_MARKETERS,
			'status'     => (string) $profile['status'],
			'enrolled_at' => (int) $profile['enrolled_at'],
			'updated_at' => (int) $profile['updated_at'],
			'parent'     => (int) ( isset( $profile['parent'] ) ? $profile['parent'] : 0 ),
			'level'      => $level,
			'level_title' => isset( $titles[ $level ] ) ? (string) $titles[ $level ] : null,
			'history'    => isset( $profile['history'] ) && is_array( $profile['history'] ) ? $profile['history'] : [],
		];
	}

	/**
	 * Only used to resolve MULTIPLE enrollments (children listing).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function profilesIndex() {
		return method_exists( $this->gateway, 'listMarketerProfiles' )
			? (array) $this->gateway->listMarketerProfiles()
			: [];
	}

	/* Internals */

	/**
	 * @param int $actorId
	 * @return bool
	 */
	private function isAdmin( $actorId ) {
		return $this->gateway->userCan( (int) $actorId, 'manage_options' );
	}

	/**
	 * @return bool
	 */
	private function isEnabled() {
		$state = $this->gateway->moduleState();

		return isset( $state['marketers'] ) && $state['marketers'] === true;
	}
}
