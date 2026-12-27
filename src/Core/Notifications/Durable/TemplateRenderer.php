<?php
/**
 * Safe localized template/placeholder renderer (ER-09a; P9-PO-29).
 *
 * Rules enforced here:
 *   - placeholder keys must be declared by the category allow-list;
 *   - prohibited secret keys are never rendered, even if a category is
 *     misconfigured;
 *   - every substitution is context-escaped;
 *   - unknown placeholders fail closed (null), never rendered literally;
 *   - title/body length is bounded.
 *
 * The same rendered snapshot feeds In-App and Email so neither channel can
 * invent different content. No eval/arbitrary PHP is possible.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TemplateRenderer {

	const MAX_TITLE = 255;
	const MAX_BODY  = 20000;

	/** @var NotificationStoreInterface */
	private $store;

	/**
	 * @param NotificationStoreInterface $store
	 */
	public function __construct( NotificationStoreInterface $store ) {
		$this->store = $store;
	}

	/**
	 * Render one notification content snapshot.
	 *
	 * @param string               $importanceKey
	 * @param string               $categoryKey
	 * @param string               $locale        en|fa
	 * @param array<string, mixed> $context       title, message + approved fields.
	 * @return array{title: string, body: string}|null
	 */
	public function render( $importanceKey, $categoryKey, $locale, array $context ) {
		$locale = in_array( (string) $locale, [ 'en', 'fa' ], true ) ? (string) $locale : 'en';
		$row    = $this->store->template( (string) $importanceKey, $locale );
		if ( ! is_array( $row ) || empty( $row['active'] ) ) {
			$row = $this->store->template( (string) $importanceKey, 'en' );
		}
		if ( ! is_array( $row ) ) {
			return null;
		}

		$allowed = $this->allowedFields( (string) $categoryKey );

		$title = $this->renderString( (string) ( $row['title_template'] ?? '' ), $context, $allowed );
		$body  = $this->renderString( (string) ( $row['body_template'] ?? '' ), $context, $allowed );
		if ( null === $title || null === $body ) {
			return null;
		}
		if ( '' === trim( $title ) || '' === trim( $body ) ) {
			return null;
		}
		if ( $this->strlen( $title ) > self::MAX_TITLE || $this->strlen( $body ) > self::MAX_BODY ) {
			return null;
		}

		return [ 'title' => $title, 'body' => $body ];
	}

	/**
	 * Preview with representative context; identical safety rules.
	 *
	 * @param string               $importanceKey
	 * @param string               $categoryKey
	 * @param string               $locale
	 * @param array<string, mixed> $context
	 * @return array{title: string, body: string}|null
	 */
	public function preview( $importanceKey, $categoryKey, $locale, array $context ) {
		return $this->render( $importanceKey, $categoryKey, $locale, $context );
	}

	/**
	 * @param string $categoryKey
	 * @return array<string, bool>
	 */
	private function allowedFields( $categoryKey ) {
		$allowed = [];
		foreach ( NotificationDefaults::universalFields() as $field ) {
			$allowed[ (string) $field ] = true;
		}
		foreach ( $this->store->categoryFields( (string) $categoryKey ) as $field ) {
			$allowed[ (string) $field ] = true;
		}
		foreach ( NotificationDefaults::prohibitedFields() as $field ) {
			unset( $allowed[ (string) $field ] );
		}

		return $allowed;
	}

	/**
	 * @param string                $template
	 * @param array<string, mixed>  $context
	 * @param array<string, bool>   $allowed
	 * @return string|null
	 */
	private function renderString( $template, array $context, array $allowed ) {
		$template = (string) $template;
		if ( '' === $template ) {
			return '';
		}

		$result = preg_replace_callback(
			'/\{\{\s*([a-zA-Z0-9_.\-]+)\s*\}\}/',
			function ( $matches ) use ( $context, $allowed ) {
				$key = (string) $matches[1];
				if ( ! isset( $allowed[ $key ] ) ) {
					return "\0INVALID\0";
				}
				if ( in_array( $key, NotificationDefaults::prohibitedFields(), true ) ) {
					return "\0INVALID\0";
				}
				if ( ! array_key_exists( $key, $context ) ) {
					return "\0INVALID\0";
				}
				return $this->escape( $context[ $key ] );
			},
			$template
		);

		if ( null === $result || false !== strpos( $result, "\0INVALID\0" ) ) {
			return null;
		}
		// Unmatched or malformed placeholders fail closed.
		if ( preg_match( '/\{\{|\}\}/', $result ) ) {
			return null;
		}

		return $result;
	}

	/**
	 * @param mixed $value
	 * @return string
	 */
	private function escape( $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return '';
		}
		$string = (string) $value;
		if ( function_exists( 'esc_html' ) ) {
			return (string) esc_html( $string );
		}

		return htmlspecialchars( $string, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	/**
	 * @param string $value
	 * @return int
	 */
	private function strlen( $value ) {
		return function_exists( 'mb_strlen' ) ? (int) mb_strlen( $value, 'UTF-8' ) : strlen( $value );
	}
}
