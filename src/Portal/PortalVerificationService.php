<?php
/**
 * Representative verification documents (portal self-service).
 *
 * Reuses the EXISTING Representative verification model: the two document
 * kinds (`personal`, `address`), the user meta records
 * `representative_personal_info` / `representative_address_info`, the
 * status meta `representative_personal_verify_status` /
 * `representative_address_verify_status` and the existing vocabulary
 * (`submitted`, `approved`, `rejected`). No new document kind, category or
 * business rule is introduced.
 *
 * Authorization: the caller is always the authenticated Representative
 * resolved by the portal pipeline; no target user id is accepted. All data
 * written here concerns only that user.
 *
 * Upload validation: a single document file per submission, limited to
 * JPG/JPEG/PNG/PDF, checked with the WordPress MIME map and a 5 MB size
 * limit before the file is stored with `wp_upload_bits`.
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PortalVerificationService {

	const KIND_PERSONAL = 'personal';
	const KIND_ADDRESS  = 'address';

	const STATUS_SUBMITTED = 'submitted';

	const MAX_FILE_BYTES = 5242880; // 5 MB.

	const ERR_BAD_KIND     = 'invalid_kind';
	const ERR_FIELDS       = 'invalid_fields';
	const ERR_FILE_REQUIRED = 'file_required';
	const ERR_FILE_TYPE    = 'invalid_file_type';
	const ERR_FILE_SIZE    = 'file_too_large';
	const ERR_UPLOAD       = 'upload_failed';

	/**
	 * @var array<string, string>
	 */
	private static $mimes = [
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'pdf'          => 'application/pdf',
	];

	/**
	 * Meta key for one document kind.
	 *
	 * @param string $kind personal|address.
	 * @return string
	 */
	private function infoKey( $kind ) {
		return self::KIND_PERSONAL === $kind ? 'representative_personal_info' : 'representative_address_info';
	}

	/**
	 * @param string $kind personal|address.
	 * @return string
	 */
	private function statusKey( $kind ) {
		return self::KIND_PERSONAL === $kind
			? 'representative_personal_verify_status'
			: 'representative_address_verify_status';
	}

	/**
	 * Own verification projection (no file system paths).
	 *
	 * @param int $userId Authenticated Representative id.
	 * @return array<string, mixed>
	 */
	public function summary( $userId ) {
		$userId = (int) $userId;

		return [
			'personal' => $this->kindSummary( $userId, self::KIND_PERSONAL ),
			'address'  => $this->kindSummary( $userId, self::KIND_ADDRESS ),
		];
	}

	/**
	 * @param int    $userId User id.
	 * @param string $kind   personal|address.
	 * @return array<string, mixed>
	 */
	private function kindSummary( $userId, $kind ) {
		$info   = $this->infoArray( $userId, $kind );
		$status = (string) get_user_meta( $userId, $this->statusKey( $kind ), true );
		$fields = [];

		if ( self::KIND_PERSONAL === $kind ) {
			$fields = [
				'firstname'    => $this->stringField( $info, 'firstname', (string) get_user_meta( $userId, 'first_name', true ) ),
				'lastname'     => $this->stringField( $info, 'lastname', (string) get_user_meta( $userId, 'last_name', true ) ),
				'tel'          => $this->stringField( $info, 'tel' ),
				'mobile'       => $this->stringField( $info, 'mobile' ),
				'nationalcode' => $this->stringField( $info, 'nationalcode' ),
				'email'        => $this->stringField( $info, 'email' ),
				'bank'         => $this->stringField( $info, 'bank' ),
				'shaba'        => $this->stringField( $info, 'shaba' ),
				'type'         => $this->stringField( $info, 'type' ),
				'description'  => $this->stringField( $info, 'description' ),
			];
		} else {
			$fields = [
				'address'    => $this->stringField( $info, 'address' ),
				'address2'   => $this->stringField( $info, 'address2' ),
				'state'      => $this->stringField( $info, 'state' ),
				'postalcode' => $this->stringField( $info, 'postalcode' ),
			];
		}

		return [
			'kind'   => $kind,
			'status' => $status,
			'fields' => $fields,
			'files'  => $this->publicFiles( $info ),
		];
	}

	/**
	 * @param int    $userId User id.
	 * @param string $kind   Kind.
	 * @return array<string, mixed>
	 */
	private function infoArray( $userId, $kind ) {
		$value = get_user_meta( $userId, $this->infoKey( $kind ), true );

		return is_array( $value ) ? $value : [];
	}

	/**
	 * @param array<string, mixed> $info  Stored info.
	 * @param string               $key   Field key.
	 * @param string               $fallback Default.
	 * @return string
	 */
	private function stringField( array $info, $key, $fallback = '' ) {
		if ( isset( $info[ $key ] ) && is_scalar( $info[ $key ] ) ) {
			return (string) $info[ $key ];
		}

		return (string) $fallback;
	}

	/**
	 * Public allow-list of uploaded files: safe http(s) URL and MIME type
	 * only (never the server path).
	 *
	 * @param array<string, mixed> $info Stored info.
	 * @return array<int, array{url: string, type: string}>
	 */
	private function publicFiles( array $info ) {
		$out = [];
		if ( ! isset( $info['files'] ) || ! is_array( $info['files'] ) ) {
			return $out;
		}
		foreach ( $info['files'] as $file ) {
			if ( ! is_array( $file ) ) {
				continue;
			}
			$url = isset( $file['url'] ) && is_string( $file['url'] ) ? $file['url'] : '';
			if ( '' === $url || ! preg_match( '#^https?://#i', $url ) ) {
				continue;
			}
			$out[] = [
				'url'  => $url,
				'type' => isset( $file['type'] ) && is_string( $file['type'] ) ? $file['type'] : '',
			];
		}

		return $out;
	}

	/**
	 * Submit one document kind for the authenticated Representative.
	 *
	 * @param int                 $userId Authenticated user id.
	 * @param string              $kind   personal|address.
	 * @param array<string, mixed> $input Request fields.
	 * @param array<string, mixed>|null $file One uploaded file entry (name/tmp_name/error/size).
	 * @return array{ok: bool, reason: string, summary: array<string, mixed>}
	 */
	public function submit( $userId, $kind, array $input, $file ) {
		$userId = (int) $userId;
		$kind   = is_string( $kind ) ? strtolower( trim( $kind ) ) : '';

		if ( ! in_array( $kind, [ self::KIND_PERSONAL, self::KIND_ADDRESS ], true ) ) {
			return $this->failure( self::ERR_BAD_KIND );
		}
		if ( $userId < 1 || ! function_exists( 'get_userdata' ) || ! get_userdata( $userId ) ) {
			return $this->failure( self::ERR_FIELDS );
		}

		$clean = self::KIND_PERSONAL === $kind
			? $this->validatePersonal( $input )
			: $this->validateAddress( $input );
		if ( null === $clean ) {
			return $this->failure( self::ERR_FIELDS );
		}

		$upload = $this->storeUpload( $file );
		if ( ! empty( $upload['error'] ) ) {
			return $this->failure( (string) $upload['error'] );
		}

		$existing = $this->infoArray( $userId, $kind );
		$this->removeStoredFiles( $existing );

		/* Store a normalized path: update_user_meta() unslashes values, which
		 * would strip Windows backslashes from the server path. */
		$storedPath = function_exists( 'wp_normalize_path' )
			? wp_normalize_path( (string) $upload['file'] )
			: str_replace( '\\', '/', (string) $upload['file'] );

		$doc = [
			'file' => $storedPath,
			'url'  => (string) $upload['url'],
			'type' => (string) $upload['type'],
		];

		if ( self::KIND_PERSONAL === $kind ) {
			$record = array_merge( [ 'userId' => $userId ], $clean, [ 'files' => [ wp_generate_uuid4() => $doc ] ] );
			update_user_meta( $userId, 'first_name', $clean['firstname'] );
			update_user_meta( $userId, 'last_name', $clean['lastname'] );
		} else {
			$record = array_merge( [ 'id' => $userId ], $clean, [ 'files' => [ wp_generate_uuid4() => $doc ] ] );
		}

		update_user_meta( $userId, $this->infoKey( $kind ), $record );
		update_user_meta( $userId, $this->statusKey( $kind ), self::STATUS_SUBMITTED );
		update_user_meta( $userId, 'synergy_enable_selling', 'no' );

		return [
			'ok'      => true,
			'reason'  => '',
			'summary' => $this->summary( $userId ),
		];
	}

	/**
	 * Same field rules as the existing Representative verification form
	 * (RepresentativeDashboard). Returns null when any required field is
	 * invalid.
	 *
	 * @param array<string, mixed> $input Raw fields.
	 * @return array<string, string>|null
	 */
	private function validatePersonal( array $input ) {
		$field = static function ( $key ) use ( $input ) {
			$value = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? (string) $input[ $key ] : '';

			return sanitize_text_field( $value );
		};

		$firstname    = $field( 'firstname' );
		$lastname     = $field( 'lastname' );
		$tel          = $field( 'tel' );
		$mobile       = $field( 'mobile' );
		$nationalcode = $field( 'nationalcode' );
		$email        = sanitize_email( $field( 'email' ) );
		$bank         = $field( 'bank' );
		$shaba        = $field( 'shaba' );
		$type         = $field( 'type' );
		$description  = $field( 'description' );

		if ( '' === $firstname || '' === $lastname || '' === $bank || '' === $type ) {
			return null;
		}
		if ( ! preg_match( '/^0[0-9]{2,}[0-9]{8}$/', $tel ) ) {
			return null;
		}
		if ( ! preg_match( '/^09(0[1-2]|1[0-9]|3[0-9]|2[0-1])-?[0-9]{3}-?[0-9]{4}$/', $mobile ) ) {
			return null;
		}
		if ( ! preg_match( '/^[0-9]{10}$/', $nationalcode ) ) {
			return null;
		}
		if ( '' === $email || ! is_email( $email ) ) {
			return null;
		}
		if ( ! preg_match( '/^[0-9]{10}$/', $shaba ) ) {
			return null;
		}

		return [
			'firstname'    => $firstname,
			'lastname'     => $lastname,
			'tel'          => $tel,
			'mobile'       => $mobile,
			'nationalcode' => $nationalcode,
			'email'        => $email,
			'bank'         => $bank,
			'shaba'        => $shaba,
			'type'         => $type,
			'description'  => $description,
		];
	}

	/**
	 * @param array<string, mixed> $input Raw fields.
	 * @return array<string, string>|null
	 */
	private function validateAddress( array $input ) {
		$field = static function ( $key ) use ( $input ) {
			$value = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? (string) $input[ $key ] : '';

			return sanitize_text_field( $value );
		};

		$address    = $field( 'address' );
		$address2   = $field( 'address2' );
		$state      = $field( 'state' );
		$postalcode = $field( 'postalcode' );

		if ( '' === $address || '' === $state ) {
			return null;
		}
		if ( ! preg_match( '/^[0-9]{11}$/', $postalcode ) ) {
			return null;
		}

		return [
			'address'    => $address,
			'address2'   => $address2,
			'state'      => $state,
			'postalcode' => $postalcode,
		];
	}

	/**
	 * Validates and stores ONE uploaded document.
	 *
	 * @param array<string, mixed>|null $file Upload entry.
	 * @return array{error?: string, file?: string, url?: string, type?: string}
	 */
	private function storeUpload( $file ) {
		if ( ! is_array( $file ) || empty( $file['tmp_name'] ) || empty( $file['name'] ) ) {
			return [ 'error' => self::ERR_FILE_REQUIRED ];
		}
		if ( isset( $file['error'] ) && UPLOAD_ERR_OK !== (int) $file['error'] ) {
			$code = (int) $file['error'];
			if ( in_array( $code, [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ], true ) ) {
				return [ 'error' => self::ERR_FILE_SIZE ];
			}

			return [ 'error' => self::ERR_UPLOAD ];
		}

		$tmp  = (string) $file['tmp_name'];
		/* Random prefix: the stored file name is not guessable. */
		$name = wp_generate_uuid4() . '-' . sanitize_file_name( (string) $file['name'] );
		if ( '' === $name || ! is_uploaded_file( $tmp ) ) {
			return [ 'error' => self::ERR_UPLOAD ];
		}
		$size = isset( $file['size'] ) ? (int) $file['size'] : (int) @filesize( $tmp );
		if ( $size <= 0 ) {
			return [ 'error' => self::ERR_UPLOAD ];
		}
		if ( $size > self::MAX_FILE_BYTES ) {
			return [ 'error' => self::ERR_FILE_SIZE ];
		}

		$checked = wp_check_filetype_and_ext( $tmp, $name, self::$mimes );
		if ( empty( $checked['ext'] ) || empty( $checked['type'] ) ) {
			return [ 'error' => self::ERR_FILE_TYPE ];
		}

		$upload = wp_upload_bits( $name, null, file_get_contents( $tmp ) );
		if ( ! is_array( $upload ) || ! empty( $upload['error'] ) ) {
			return [ 'error' => self::ERR_UPLOAD ];
		}

		return [
			'file' => (string) $upload['file'],
			'url'  => (string) $upload['url'],
			'type' => (string) $upload['type'],
		];
	}

	/**
	 * Resolve ONE own stored document for an authorized download. Returns
	 * null unless the file belongs to the caller's own record and lies
	 * inside the uploads directory.
	 *
	 * @param int    $userId Authenticated Representative id.
	 * @param string $kind   personal|address.
	 * @param int    $index  Zero-based file index in the own record.
	 * @return array{path: string, type: string, name: string}|null
	 */
	public function ownFile( $userId, $kind, $index ) {
		$userId = (int) $userId;
		$kind   = is_string( $kind ) ? strtolower( trim( $kind ) ) : '';
		$index  = (int) $index;
		if ( ! in_array( $kind, [ self::KIND_PERSONAL, self::KIND_ADDRESS ], true ) || $index < 0 ) {
			return null;
		}
		$info = $this->infoArray( $userId, $kind );
		if ( ! isset( $info['files'] ) || ! is_array( $info['files'] ) ) {
			return null;
		}
		$list = array_values( $info['files'] );
		if ( ! isset( $list[ $index ] ) || ! is_array( $list[ $index ] ) ) {
			return null;
		}
		$doc = $list[ $index ];
		if ( empty( $doc['file'] ) || ! is_string( $doc['file'] ) ) {
			return null;
		}
		$base = wp_upload_dir();
		$root = isset( $base['basedir'] ) ? realpath( (string) $base['basedir'] ) : false;
		$real = realpath( $doc['file'] );
		if ( false === $root || false === $real || 0 !== strpos( $real, $root . DIRECTORY_SEPARATOR ) || ! is_file( $real ) ) {
			return null;
		}

		return [
			'path' => $real,
			'type' => isset( $doc['type'] ) && is_string( $doc['type'] ) ? $doc['type'] : 'application/octet-stream',
			'name' => basename( $real ),
		];
	}

	/**
	 * Deletes a previously stored own document file (inside the uploads
	 * directory only).
	 *
	 * @param array<string, mixed> $existing Existing info record.
	 * @return void
	 */
	private function removeStoredFiles( array $existing ) {
		if ( ! isset( $existing['files'] ) || ! is_array( $existing['files'] ) ) {
			return;
		}
		$base = wp_upload_dir();
		$root = isset( $base['basedir'] ) ? realpath( (string) $base['basedir'] ) : false;
		if ( false === $root ) {
			return;
		}
		foreach ( $existing['files'] as $doc ) {
			if ( ! is_array( $doc ) || empty( $doc['file'] ) || ! is_string( $doc['file'] ) ) {
				continue;
			}
			$real = realpath( $doc['file'] );
			if ( false !== $real && 0 === strpos( $real, $root . DIRECTORY_SEPARATOR ) && is_file( $real ) ) {
				@unlink( $real );
			}
		}
	}

	/**
	 * @param string $reason Reason code.
	 * @return array{ok: bool, reason: string, summary: array<string, mixed>}
	 */
	private function failure( $reason ) {
		return [
			'ok'      => false,
			'reason'  => (string) $reason,
			'summary' => [],
		];
	}
}
