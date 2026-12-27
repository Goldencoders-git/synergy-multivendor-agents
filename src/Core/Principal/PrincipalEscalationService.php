<?php
/**
 * Principal escalation requests (gap-closure mission, PO-AGREEMENT-01).
 *
 * Requests outside a Business Manager's authority are routed to the
 * platform administrator as a durable escalation record. Storage is one
 * option (`sma_principal_escalations`) so the class is unit-testable
 * without WordPress. No financial operation is ever performed here.
 *
 * @package SMA\Core\Principal
 */

namespace SMA\Core\Principal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PrincipalEscalationService {

	const OPTION = 'sma_principal_escalations';

	const STATUS_OPEN     = 'open';
	const STATUS_RESOLVED = 'resolved';

	const MAX_SUBJECT = 191;
	const MAX_MESSAGE = 2000;

	const REASON_INVALID_INPUT = 'invalid_input';
	const REASON_NOT_FOUND     = 'not_found';

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function all() {
		$raw = function_exists( 'get_option' ) ? get_option( self::OPTION, [] ) : [];
		if ( ! is_array( $raw ) ) {
			return [];
		}

		$rows = [];
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
			if ( $id < 1 ) {
				continue;
			}
			$rows[] = [
				'id'             => $id,
				'principal_key'  => isset( $row['principal_key'] ) ? (string) $row['principal_key'] : '',
				'user_id'        => isset( $row['user_id'] ) ? (int) $row['user_id'] : 0,
				'subject'        => isset( $row['subject'] ) ? (string) $row['subject'] : '',
				'message'        => isset( $row['message'] ) ? (string) $row['message'] : '',
				'status'         => isset( $row['status'] ) && self::STATUS_RESOLVED === (string) $row['status']
					? self::STATUS_RESOLVED
					: self::STATUS_OPEN,
				'created_at'     => isset( $row['created_at'] ) ? (string) $row['created_at'] : '',
				'resolved_by'    => isset( $row['resolved_by'] ) ? (int) $row['resolved_by'] : 0,
				'resolved_at'    => isset( $row['resolved_at'] ) ? (string) $row['resolved_at'] : '',
				'resolution'     => isset( $row['resolution'] ) ? (string) $row['resolution'] : '',
			];
		}

		return $rows;
	}

	/**
	 * @param string $principal_key Principal key.
	 * @return array<int, array<string, mixed>>
	 */
	public function forPrincipal( $principal_key ) {
		$principal_key = (string) $principal_key;
		$rows          = [];
		foreach ( $this->all() as $row ) {
			if ( $row['principal_key'] === $principal_key ) {
				$rows[] = $row;
			}
		}

		return array_reverse( $rows );
	}

	/**
	 * Store one escalation. Server-derived principal key and user id only.
	 *
	 * @param string $principal_key Resolved Principal key.
	 * @param int    $user_id       Authenticated manager id.
	 * @param string $subject       Short subject.
	 * @param string $message       Message body.
	 * @return array{ok: bool, reason: string, id: int}
	 */
	public function submit( $principal_key, $user_id, $subject, $message ) {
		$principal_key = trim( (string) $principal_key );
		$user_id       = (int) $user_id;
		$subject       = trim( (string) $subject );
		$message       = trim( (string) $message );

		if ( '' === $principal_key || $user_id < 1 || '' === $subject || '' === $message ) {
			return [ 'ok' => false, 'reason' => self::REASON_INVALID_INPUT, 'id' => 0 ];
		}
		if ( mb_strlen( $subject ) > self::MAX_SUBJECT || mb_strlen( $message ) > self::MAX_MESSAGE ) {
			return [ 'ok' => false, 'reason' => self::REASON_INVALID_INPUT, 'id' => 0 ];
		}
		if ( function_exists( 'sanitize_text_field' ) ) {
			$subject = (string) sanitize_text_field( $subject );
			$message = (string) sanitize_textarea_field( $message );
		}

		$rows   = $this->all();
		$max_id = 0;
		foreach ( $rows as $row ) {
			$max_id = max( $max_id, (int) $row['id'] );
		}
		$id     = $max_id + 1;
		$rows[] = [
			'id'            => $id,
			'principal_key' => $principal_key,
			'user_id'       => $user_id,
			'subject'       => $subject,
			'message'       => $message,
			'status'        => self::STATUS_OPEN,
			'created_at'    => gmdate( 'Y-m-d H:i:s' ),
			'resolved_by'   => 0,
			'resolved_at'   => '',
			'resolution'    => '',
		];

		if ( ! $this->save( $rows ) ) {
			return [ 'ok' => false, 'reason' => self::REASON_INVALID_INPUT, 'id' => 0 ];
		}

		return [ 'ok' => true, 'reason' => '', 'id' => $id ];
	}

	/**
	 * Mark one escalation resolved (administrator only, gated by caller).
	 *
	 * @param int    $id       Escalation id.
	 * @param int    $actor_id Administrator id.
	 * @param string $note     Resolution note.
	 * @return array{ok: bool, reason: string}
	 */
	public function resolve( $id, $actor_id, $note = '' ) {
		$id   = (int) $id;
		$rows = $this->all();
		$hit  = false;
		foreach ( $rows as $index => $row ) {
			if ( (int) $row['id'] !== $id ) {
				continue;
			}
			$rows[ $index ]['status']      = self::STATUS_RESOLVED;
			$rows[ $index ]['resolved_by'] = (int) $actor_id;
			$rows[ $index ]['resolved_at'] = gmdate( 'Y-m-d H:i:s' );
			$rows[ $index ]['resolution']  = function_exists( 'sanitize_textarea_field' )
				? (string) sanitize_textarea_field( (string) $note )
				: substr( (string) $note, 0, self::MAX_MESSAGE );
			$hit = true;
			break;
		}
		if ( ! $hit ) {
			return [ 'ok' => false, 'reason' => self::REASON_NOT_FOUND ];
		}
		if ( ! $this->save( $rows ) ) {
			return [ 'ok' => false, 'reason' => self::REASON_INVALID_INPUT ];
		}

		return [ 'ok' => true, 'reason' => '' ];
	}

	/**
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @return bool
	 */
	private function save( array $rows ) {
		if ( ! function_exists( 'update_option' ) ) {
			return false;
		}

		return (bool) update_option( self::OPTION, array_values( $rows ), false );
	}
}
