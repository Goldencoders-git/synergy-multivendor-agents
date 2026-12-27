<?php
/**
 * In-product Help Center content registry (User Guide addendum).
 *
 * ONE source of truth for the in-product guides. Every guide lives in a
 * localized JSON file under `src/Help/content/{guide}.{locale}.json`, so a
 * product change updates one topic instead of several conflicting copies.
 *
 * Server-authoritative visibility:
 *   - the guide key is derived from the resolved identity, never from a
 *     request parameter;
 *   - a topic may declare `show_if`, a named capability/level flag the
 *     server computes per request (for example `contact_access` or
 *     `supervises_marketers`). A topic whose flag is not true is removed
 *     before the payload leaves the server;
 *   - the admin guide is only served by the admin-gated route and is never
 *     reachable through a portal route.
 *
 * The class is pure (filesystem + arrays only) so it is unit-testable
 * without WordPress.
 *
 * @package SMA\Help
 */

namespace SMA\Help;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HelpCenter {

	const LOCALE_EN = 'en';
	const LOCALE_FA = 'fa';

	const GUIDE_ADMIN          = 'admin';
	const GUIDE_PRINCIPAL      = 'principal';
	const GUIDE_REPRESENTATIVE = 'representative';
	const GUIDE_MARKETER       = 'marketer';
	const GUIDE_AFFILIATE      = 'affiliate';
	const GUIDE_CUSTOMER       = 'customer';

	/**
	 * Closed guide-key allow-list (also the path-traversal guard).
	 *
	 * @var string[]
	 */
	const GUIDES = [
		self::GUIDE_ADMIN,
		self::GUIDE_PRINCIPAL,
		self::GUIDE_REPRESENTATIVE,
		self::GUIDE_MARKETER,
		self::GUIDE_AFFILIATE,
		self::GUIDE_CUSTOMER,
	];

	/**
	 * @var string[]
	 */
	const LOCALES = [ self::LOCALE_EN, self::LOCALE_FA ];

	/**
	 * Content directory.
	 *
	 * @return string
	 */
	public static function content_dir() {
		return __DIR__ . '/content';
	}

	/**
	 * @param mixed $locale Raw locale string (for example `fa_IR`).
	 * @return string `en` or `fa`.
	 */
	public static function normalize_locale( $locale ) {
		$locale = strtolower( (string) $locale );

		return 0 === strpos( $locale, self::LOCALE_FA ) ? self::LOCALE_FA : self::LOCALE_EN;
	}

	/**
	 * Site locale through WordPress when present.
	 *
	 * @return string
	 */
	public static function current_locale() {
		$locale = function_exists( 'get_locale' ) ? get_locale() : self::LOCALE_EN;

		return self::normalize_locale( $locale );
	}

	/**
	 * Whether a guide key is known.
	 *
	 * @param mixed $guide_key
	 * @return bool
	 */
	public static function is_guide( $guide_key ) {
		return is_string( $guide_key ) && in_array( $guide_key, self::GUIDES, true );
	}

	/**
	 * Load one localized guide. Falls back to English, never to another
	 * guide and never to a path outside the content directory.
	 *
	 * @param string      $guide_key Guide key (allow-listed).
	 * @param string|null $locale    Locale override.
	 * @return array<string, mixed>|null
	 */
	public static function guide( $guide_key, $locale = null ) {
		if ( ! self::is_guide( $guide_key ) ) {
			return null;
		}

		$locale   = null === $locale ? self::current_locale() : self::normalize_locale( $locale );
		$filename = $guide_key . '.' . $locale . '.json';
		$fallback = $guide_key . '.' . self::LOCALE_EN . '.json';
		$dir      = self::content_dir();

		$file = $dir . '/' . $filename;
		if ( ! is_file( $file ) ) {
			$file = $dir . '/' . $fallback;
		}
		if ( ! is_file( $file ) ) {
			return null;
		}

		$raw  = file_get_contents( $file );
		$data = is_string( $raw ) ? json_decode( $raw, true ) : null;

		return is_array( $data ) ? $data : null;
	}

	/**
	 * Complete Site Administrator guide.
	 *
	 * @param string|null $locale Locale override.
	 * @return array<string, mixed>
	 */
	public static function admin_payload( $locale = null ) {
		$locale = null === $locale ? self::current_locale() : self::normalize_locale( $locale );
		$guide  = self::guide( self::GUIDE_ADMIN, $locale );

		return self::payload( self::GUIDE_ADMIN, 'administrator', $guide, $locale, [] );
	}

	/**
	 * Role- and level-aware portal guide. Only the guide of the resolved
	 * role is loaded; topics whose `show_if` flag is not true are removed.
	 *
	 * @param string               $role   Resolved portal role.
	 * @param array<string, mixed> $flags  Server-derived level/capability flags.
	 * @param string|null          $locale Locale override.
	 * @return array<string, mixed>|null
	 */
	public static function portal_payload( $role, array $flags, $locale = null ) {
		$map = [
			'principal'      => self::GUIDE_PRINCIPAL,
			'representative' => self::GUIDE_REPRESENTATIVE,
			'marketer'       => self::GUIDE_MARKETER,
			'affiliate'      => self::GUIDE_AFFILIATE,
		];
		$role = is_string( $role ) ? strtolower( $role ) : '';
		if ( ! isset( $map[ $role ] ) ) {
			return null;
		}

		$locale = null === $locale ? self::current_locale() : self::normalize_locale( $locale );
		$guide  = self::guide( $map[ $role ], $locale );
		if ( null === $guide ) {
			return null;
		}
		$guide = self::filter_by_flags( $guide, $flags );

		return self::payload( $map[ $role ], $role, $guide, $locale, $flags );
	}

	/**
	 * Customer (client portal) guide.
	 *
	 * @param string|null $locale Locale override.
	 * @return array<string, mixed>
	 */
	public static function client_payload( $locale = null ) {
		$locale = null === $locale ? self::current_locale() : self::normalize_locale( $locale );
		$guide  = self::guide( self::GUIDE_CUSTOMER, $locale );

		return self::payload( self::GUIDE_CUSTOMER, 'customer', $guide, $locale, [] );
	}

	/**
	 * Removes every topic whose `show_if` flag is not true, then every
	 * chapter left with no topic. Topics without `show_if` always remain.
	 * The result is a new array; the inputs are not modified.
	 *
	 * @param array<string, mixed> $guide Guide data.
	 * @param array<string, mixed> $flags Server-derived flags.
	 * @return array<string, mixed>
	 */
	public static function filter_by_flags( array $guide, array $flags ) {
		$chapters = isset( $guide['chapters'] ) && is_array( $guide['chapters'] ) ? $guide['chapters'] : [];
		$kept     = [];

		foreach ( $chapters as $chapter ) {
			if ( ! is_array( $chapter ) ) {
				continue;
			}
			if ( self::hidden( $chapter, $flags ) ) {
				continue;
			}

			$topics = isset( $chapter['topics'] ) && is_array( $chapter['topics'] ) ? $chapter['topics'] : [];
			$kept_topics = [];
			foreach ( $topics as $topic ) {
				if ( ! is_array( $topic ) || self::hidden( $topic, $flags ) ) {
					continue;
				}
				$kept_topics[] = $topic;
			}

			if ( empty( $kept_topics ) ) {
				continue;
			}
			$chapter['topics'] = $kept_topics;
			$kept[]            = $chapter;
		}

		$guide['chapters'] = $kept;

		return $guide;
	}

	/**
	 * @param array<string, mixed> $node  Chapter or topic.
	 * @param array<string, mixed> $flags Flags.
	 * @return bool
	 */
	private static function hidden( array $node, array $flags ) {
		if ( ! isset( $node['show_if'] ) || '' === $node['show_if'] ) {
			return false;
		}

		$key = (string) $node['show_if'];

		return empty( $flags[ $key ] );
	}

	/**
	 * @param string               $guide_key Guide key.
	 * @param string               $audience  Resolved audience.
	 * @param array<string,mixed>|null $guide Guide data.
	 * @param string               $locale    Locale.
	 * @param array<string, mixed> $flags     Public (non-sensitive) flags.
	 * @return array<string, mixed>
	 */
	private static function payload( $guide_key, $audience, $guide, $locale, array $flags ) {
		$guide = is_array( $guide ) ? $guide : [];

		return [
			'guide'      => $guide_key,
			'audience'   => $audience,
			'locale'     => $locale,
			'version'    => isset( $guide['version'] ) ? (string) $guide['version'] : '1',
			'title'      => isset( $guide['title'] ) ? (string) $guide['title'] : '',
			'intro'      => isset( $guide['intro'] ) ? (string) $guide['intro'] : '',
			'updated'    => isset( $guide['updated'] ) ? (string) $guide['updated'] : '',
			'chapters'   => isset( $guide['chapters'] ) && is_array( $guide['chapters'] ) ? array_values( $guide['chapters'] ) : [],
			'flags'      => array_map( static function ( $value ) {
				return (bool) $value;
			}, $flags ),
		];
	}
}
