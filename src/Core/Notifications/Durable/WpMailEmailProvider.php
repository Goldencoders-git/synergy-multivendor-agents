<?php
/**
 * Baseline `wp_mail` email provider (ER-07a).
 *
 * No commercial provider, no open tracking and no credentials. Addresses are
 * validated and CR/LF header injection is rejected.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WpMailEmailProvider implements EmailProviderInterface {

	const KEY = 'core.wp_mail';

	/** @var callable|null */
	private $mailer;

	/**
	 * @param callable|null $mailer Test seam: fn(array $request): bool.
	 */
	public function __construct( $mailer = null ) {
		$this->mailer = is_callable( $mailer ) ? $mailer : null;
	}

	public function key() {
		return self::KEY;
	}

	public function isAvailable() {
		return $this->mailer !== null || function_exists( 'wp_mail' );
	}

	public function send( array $request ) {
		$to      = isset( $request['to'] ) ? (string) $request['to'] : '';
		$subject = isset( $request['subject'] ) ? (string) $request['subject'] : '';
		$body    = isset( $request['body'] ) ? (string) $request['body'] : '';
		$headers = isset( $request['headers'] ) && is_array( $request['headers'] ) ? $request['headers'] : [];

		if ( ! $this->validAddress( $to ) ) {
			return $this->failure( 'invalid_recipient', 'Recipient email address is invalid.' );
		}
		if ( preg_match( '/[\r\n]/', $subject ) || '' === trim( $subject ) ) {
			return $this->failure( 'invalid_subject', 'Email subject is invalid.' );
		}
		if ( '' === trim( $body ) ) {
			return $this->failure( 'empty_body', 'Email body is empty.' );
		}

		$cleanHeaders = [];
		foreach ( $headers as $header ) {
			$header = (string) $header;
			if ( '' === $header || preg_match( '/[\r\n]/', $header ) ) {
				return $this->failure( 'invalid_header', 'Email header is invalid.' );
			}
			$cleanHeaders[] = $header;
		}

		try {
			if ( $this->mailer !== null ) {
				$ok = (bool) call_user_func( $this->mailer, $request );
			} else {
				$ok = (bool) wp_mail( $to, $subject, $body, $cleanHeaders );
			}
		} catch ( \Throwable $error ) {
			return $this->failure( 'provider_exception', 'Email provider failed.' );
		}

		if ( ! $ok ) {
			return $this->failure( 'send_failed', 'Email provider rejected the message.' );
		}

		return [
			'ok'            => true,
			'error_code'    => '',
			'error_message' => '',
			'provider_ref'  => '',
		];
	}

	/**
	 * @param string $address
	 * @return bool
	 */
	private function validAddress( $address ) {
		if ( '' === $address || preg_match( '/[\r\n,;]/', $address ) ) {
			return false;
		}
		if ( function_exists( 'is_email' ) ) {
			return false !== is_email( $address );
		}

		return false !== filter_var( $address, FILTER_VALIDATE_EMAIL );
	}

	/**
	 * @param string $code
	 * @param string $message
	 * @return array{ok: bool, error_code: string, error_message: string, provider_ref: string}
	 */
	private function failure( $code, $message ) {
		return [
			'ok'            => false,
			'error_code'    => (string) $code,
			'error_message' => (string) $message,
			'provider_ref'  => '',
		];
	}
}
