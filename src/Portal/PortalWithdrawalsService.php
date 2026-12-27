<?php
/**
 * Representative withdrawals in the portal (PO decision 2026-12-17).
 *
 * The three legacy Representative withdraw pages are retired. This service
 * is the single withdrawal surface for a Representative: it lists the
 * caller's OWN requests (current + history/archive) with the stored
 * decision and reason, and it submits a new request.
 *
 * Invariants enforced here (server side):
 *   - the owner is always the authenticated identity; no request parameter
 *     can choose another owner;
 *   - the amount is a scalar positive number and cannot exceed the
 *     withdrawable balance;
 *   - a submitted request stores the owner, amount, description, timestamp
 *     and status 1 (Submitted) and is never updated afterwards by this
 *     service — administrators only decide (approve/reject) through the
 *     existing admin REST contract, which refuses amount/owner edits.
 *
 * Records keep the existing `rep_withdraw_type` storage and meta keys, so
 * all existing withdrawal records, the admin Withdraws screen and the audit
 * history continue to work unchanged. Nothing here deletes a record.
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

use SMA\Core\Audit\AdminAudit;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PortalWithdrawalsService {

	const STATUS_SUBMITTED = 1;
	const POST_TYPE        = 'rep_withdraw_type';

	/**
	 * Own withdrawal requests + withdrawal readiness for the caller.
	 *
	 * @param array<string, mixed> $identity  Resolved identity.
	 * @param PrincipalRef         $principal Resolved Principal (unused for ownership; kept for pipeline symmetry).
	 * @return array<string, mixed>
	 */
	public function listWithdrawals( $identity, PrincipalRef $principal ) {
		unset( $principal );
		$userId = (int) ( $identity['userId'] ?? 0 );
		if ( $userId < 1 || PortalIdentityResolver::ROLE_REPRESENTATIVE !== (string) ( $identity['role'] ?? '' ) ) {
			return [
				'items'             => [],
				'enabled'           => false,
				'withdrawable'      => 0.0,
				'currency_symbol'   => $this->currencySymbol(),
			];
		}

		$items = [];
		foreach ( $this->ownPosts( $userId ) as $post ) {
			$items[] = $this->row( $post );
		}

		usort( $items, static function ( $a, $b ) {
			return (int) $b['id'] <=> (int) $a['id'];
		} );

		return [
			'items'           => $items,
			'enabled'         => $this->isEnabled( $userId ),
			'withdrawable'    => $this->withdrawable( $userId ),
			'currency_symbol' => $this->currencySymbol(),
		];
	}

	/**
	 * Submit one new withdrawal request for the authenticated Representative.
	 *
	 * @param array<string, mixed> $identity  Resolved identity.
	 * @param PrincipalRef         $principal Resolved Principal.
	 * @param mixed                $amount    Requested amount.
	 * @param mixed                $description Optional description.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function submit( $identity, PrincipalRef $principal, $amount, $description = '' ) {
		unset( $principal );
		$userId = (int) ( $identity['userId'] ?? 0 );
		if ( $userId < 1 || PortalIdentityResolver::ROLE_REPRESENTATIVE !== (string) ( $identity['role'] ?? '' ) ) {
			return $this->error( 403, 'not_a_representative', 'Only a Representative can submit a withdrawal request.' );
		}
		if ( ! $this->isEnabled( $userId ) ) {
			return $this->error( 403, 'withdraw_disabled', 'Withdrawals are not enabled for this account.' );
		}

		$raw = is_scalar( $amount ) ? trim( (string) $amount ) : '';
		if ( '' === $raw || ! is_numeric( $raw ) ) {
			return $this->error( 400, 'invalid_amount', 'Enter a valid amount.' );
		}
		$value = (float) $raw;
		if ( ! is_finite( $value ) || $value <= 0 ) {
			return $this->error( 400, 'invalid_amount', 'The amount must be greater than zero.' );
		}
		$available = $this->withdrawable( $userId );
		if ( $value > $available ) {
			return $this->error( 400, 'over_balance', 'The requested amount is more than the withdrawable balance.' );
		}

		$note = is_scalar( $description ) ? sanitize_text_field( (string) $description ) : '';

		$postId = wp_insert_post(
			[
				'post_title'   => 'Withdraw request',
				'post_content' => 'Withdraw request',
				'post_status'  => 'publish',
				'post_type'    => self::POST_TYPE,
				'post_author'  => $userId,
			],
			true
		);
		if ( is_wp_error( $postId ) || ! $postId ) {
			return $this->error( 500, 'insert_failed', 'The withdrawal request could not be saved.' );
		}

		update_post_meta( $postId, 'representative_withdraw_amount', $raw );
		update_post_meta( $postId, 'representative_withdraw_user', $userId );
		update_post_meta( $postId, 'representative_withdraw_status', self::STATUS_SUBMITTED );
		if ( '' !== $note ) {
			update_post_meta( $postId, 'representative_withdraw_description', $note );
		}

		if ( class_exists( '\SMA\Core\Audit\AdminAudit' ) ) {
			try {
				AdminAudit::record(
					'withdraw.submitted',
					'representative_withdraw',
					(string) $postId,
					[
						'owner'  => $userId,
						'status' => self::STATUS_SUBMITTED,
					],
					0,
					$userId
				);
			} catch ( \Throwable $error ) {
				unset( $error ); // Audit must never break the submit.
			}
		}

		$post = get_post( $postId );

		return [
			'created'         => true,
			'item'            => $post ? $this->row( $post ) : null,
			'withdrawable'    => $this->withdrawable( $userId ),
			'currency_symbol' => $this->currencySymbol(),
		];
	}

	/**
	 * Own records only: meta representative_withdraw_user = caller.
	 * No request parameter participates in this query.
	 *
	 * @param int $userId
	 * @return array<int, object>
	 */
	private function ownPosts( $userId ) {
		if ( ! function_exists( 'get_posts' ) ) {
			return [];
		}

		$posts = get_posts(
			[
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'meta_query'     => [
					[
						'key'     => 'representative_withdraw_user',
						'value'   => (int) $userId,
						'compare' => '=',
						'type'    => 'NUMERIC',
					],
				],
			]
		);

		return is_array( $posts ) ? $posts : [];
	}

	/**
	 * @param object $post Withdraw record.
	 * @return array<string, mixed>
	 */
	private function row( $post ) {
		$id       = (int) $post->ID;
		$status   = (int) get_post_meta( $id, 'representative_withdraw_status', true );
		$amount   = get_post_meta( $id, 'representative_withdraw_amount', true );
		$labels   = function_exists( 'get_withdraw_status_list' ) ? get_withdraw_status_list() : [];
		$decided  = (int) get_post_meta( $id, 'representative_withdraw_decided_by', true );
		$decider  = $decided > 0 ? get_userdata( $decided ) : false;

		return [
			'id'           => $id,
			'date'         => (string) $post->post_date,
			'amount'       => is_numeric( $amount ) ? (float) $amount : 0.0,
			'status'       => $status,
			'status_label' => isset( $labels[ $status ] ) ? (string) $labels[ $status ] : '',
			'description'  => (string) get_post_meta( $id, 'representative_withdraw_description', true ),
			'decision'     => [
				'reason'          => (string) get_post_meta( $id, 'representative_withdraw_decision_reason', true ),
				'decided_by_name' => is_object( $decider ) && isset( $decider->display_name ) ? (string) $decider->display_name : '',
				'decided_at'      => (string) get_post_meta( $id, 'representative_withdraw_decided_at', true ),
			],
			'history'      => $this->history( $id ),
		];
	}

	/**
	 * Status history from the append-only administration audit, plus the
	 * original submission event when it exists. Read-only; never invents
	 * an event.
	 *
	 * @param int $id Withdraw record id.
	 * @return array<int, array<string, mixed>>
	 */
	private function history( $id ) {
		if ( ! class_exists( '\SMA\Core\Audit\AdminAudit' ) ) {
			return [];
		}
		$rows   = [];
		$labels = function_exists( 'get_withdraw_status_list' ) ? get_withdraw_status_list() : [];

					try {
				$entries = AdminAudit::query(
					[
						'entity_type' => 'representative_withdraw',
						'entity_id'   => (string) $id,
						'per_page'    => 50,
					]
				);
			} catch ( \Throwable $error ) {
				unset( $error );
				return [];
			}

			foreach ( array_reverse( $entries['items'] ?? [] ) as $item ) {
				$event = (string) ( $item['event'] ?? '' );
				if ( ! in_array( $event, [ 'withdraw.submitted', 'withdraw.status_changed' ], true ) ) {
					continue;
				}
			$detail = is_array( $item['detail'] ?? null ) ? $item['detail'] : [];
			$status = (int) ( $detail['status'] ?? 0 );
			$actor  = (int) ( $item['actor_id'] ?? 0 );
			$user   = $actor > 0 ? get_userdata( $actor ) : false;

			$rows[] = [
				'event'        => (string) ( $item['event'] ?? '' ),
				'status'       => $status,
				'status_label' => isset( $labels[ $status ] ) ? (string) $labels[ $status ] : '',
				'actor_name'   => is_object( $user ) && isset( $user->display_name ) ? (string) $user->display_name : '',
				'created_at'   => (string) ( $item['created_at'] ?? '' ),
			];
		}

		return $rows;
	}

	/**
	 * @param int $userId
	 * @return bool
	 */
	private function isEnabled( $userId ) {
		if ( ! function_exists( 'synergy_is_representative_enabled' ) ) {
			return false;
		}

		return (bool) synergy_is_representative_enabled( (int) $userId );
	}

	/**
	 * Withdrawable amount = approved commissions minus paid and pending
	 * amounts, from the existing business calculation helper. No value is
	 * computed here.
	 *
	 * @param int $userId
	 * @return float
	 */
	private function withdrawable( $userId ) {
		if ( ! function_exists( 'get_representative_withdrawable_remain' ) ) {
			return 0.0;
		}

		return (float) get_representative_withdrawable_remain( (int) $userId );
	}

	/**
	 * @return string
	 */
	private function currencySymbol() {
		if ( ! function_exists( 'get_woocommerce_currency_symbol' ) ) {
			return '';
		}

		return (string) get_woocommerce_currency_symbol();
	}

	/**
	 * @param int    $status HTTP status.
	 * @param string $code   Stable error code.
	 * @param string $message Message.
	 * @return \WP_Error
	 */
	private function error( $status, $code, $message ) {
		return new \WP_Error(
			$code,
			$message,
			[
				'status' => (int) $status,
				'reason' => (string) $code,
			]
		);
	}
}
