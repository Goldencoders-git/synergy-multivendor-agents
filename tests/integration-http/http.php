<?php
/**
 * HTTP transport for the integration-http harness (Phase 1.3.1).
 *
 * Additive test infrastructure only, never loaded by production code.
 *
 * Security design:
 *  - The base host is pinned to projects.test. Every URL (including the
 *    target of every request) is re-validated before use.
 *  - Redirects are NEVER followed: a 3xx Location pointing to a different
 *    host makes the run fail; responses are returned verbatim so the
 *    contract logic can see exactly what the server sent.
 *  - TLS verification is left enabled (never disabled); tests run against
 *    the local http://projects.test vhost (hosts file: 127.0.0.1
 *    projects.test).
 *  - The transport carries cookies for the browser-compatible AJAX flow and
 *    Basic-Auth headers for REST Application Passwords only. It never
 *    disables authentication, nonce checking or any WordPress security
 *    control.
 *
 * @package SMA_IT (tests/integration-http, global namespace — harness only)
 */

/**
 * Immutable response object.
 */
final class SMA_IT_Response {

	/** @var int */
	private $status;
	/** @var array<int,string> raw header lines */
	private $headers;
	/** @var string */
	private $body;

	public function __construct( $status, array $headers, $body ) {
		$this->status  = (int) $status;
		$this->headers = $headers;
		$this->body    = (string) $body;
	}

	public function get_status() {
		return $this->status;
	}

	public function get_headers() {
		return $this->headers;
	}

	public function get_body() {
		return $this->body;
	}

	/**
	 * Case-insensitive header lookup; returns the LAST value when repeated
	 * (Location is single, values of interest are single-valued).
	 *
	 * @param string $name Header name.
	 * @return string|null
	 */
	public function header( $name ) {
		$found = null;
		foreach ( $this->headers as $line ) {
			$prefix = strtolower( $name ) . ':';
			if ( strpos( strtolower( $line ), $prefix ) === 0 ) {
				$found = trim( substr( $line, strlen( $prefix ) ) );
			}
		}
		return $found;
	}

	/**
	 * All Set-Cookie values (order-preserving).
	 *
	 * @return array<int,string>
	 */
	public function get_set_cookies() {
		$out = array();
		foreach ( $this->headers as $line ) {
			if ( stripos( $line, 'set-cookie:' ) === 0 ) {
				$out[] = trim( substr( $line, strlen( 'set-cookie:' ) ) );
			}
		}
		return $out;
	}

	/**
	 * Decoded JSON body or null when not JSON.
	 *
	 * @return array|null
	 */
	public function json() {
		$data = json_decode( $this->body, true );
		return is_array( $data ) ? $data : null;
	}
}

/**
 * Build and validate the pinned base URL.
 *
 * @param string $base_url Configured base URL.
 * @return string Normalized base URL (scheme://host[/port]).
 */
function sma_it_validate_base_url( $base_url ) {
	$parts = parse_url( (string) $base_url );
	if ( ! is_array( $parts )
		|| empty( $parts['scheme'] ) || empty( $parts['host'] )
		|| ( isset( $parts['path'] ) && '' !== $parts['path'] && '/' !== $parts['path'] )
		|| isset( $parts['user'] ) || isset( $parts['pass'] )
		|| isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
		throw new RuntimeException( "Refusing base URL (malformed or not a plain host root): {$base_url}" );
	}

	$scheme = strtolower( $parts['scheme'] );
	$host   = strtolower( $parts['host'] );

	if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
		throw new RuntimeException( "Refusing base URL scheme '{$scheme}' (only http/https)." );
	}
	if ( 'projects.test' !== $host ) {
		throw new RuntimeException( "Refusing base URL host '{$host}' (harness only ever targets projects.test)." );
	}

	$port  = isset( $parts['port'] ) ? (int) $parts['port'] : 0;
	$allowed = ( 'http' === $scheme ) ? array( 0, 80 ) : array( 0, 443 );
	if ( ! in_array( $port, $allowed, true ) ) {
		throw new RuntimeException( "Refusing non-default port {$port} (hosts-file site must answer on its scheme's default)." );
	}

	$port_out = '';
	if ( 0 !== $port ) {
		$port_out = ':' . $port;
	}
	return $scheme . '://' . $host . $port_out;
}

/**
 * Parse one Set-Cookie value into [name, value] (before the first ';').
 *
 * @param string $raw Set-Cookie value.
 * @return array{name:string,value:string}|null
 */
function sma_it_parse_set_cookie( $raw ) {
	$pair = trim( strtok( $raw, ';' ) );
	$sep  = strpos( $pair, '=' );
	if ( false === $sep ) {
		return null;
	}
	$name  = trim( substr( $pair, 0, $sep ) );
	$value = trim( substr( $pair, $sep + 1 ) );
	if ( '' === $name ) {
		return null;
	}
	return array( 'name' => $name, 'value' => $value );
}

/**
 * cURL-backed transport with strict redirect/host discipline.
 */
final class SMA_IT_Http {

	/** @var string normalized base URL */
	private $base;
	/** @var string connect-to rewrite target (loopback only) or '' */
	private $connect_host;

	/**
	 * Optional SMA_IT_CONNECT_HOST determinism knob: when set, every request
	 * CONNECTS to this loopback address while the URL (and therefore the
	 * HTTP Host header and any TLS SNI) remains projects.test. Used on the
	 * diagnose host where the IPv4 loopback path hangs (see PREFLIGHT/
	 * README). Only ::1 or 127.0.0.0/8 literals are accepted — this can
	 * never move the target off the local machine.
	 *
	 * Ambient proxies are always disabled (CURLOPT_PROXY='') so an env-level
	 * HTTP_PROXY can never intercept or re-route harness traffic.
	 */
	public function __construct( $base_url ) {
		$this->base = sma_it_validate_base_url( $base_url );

		$connect = getenv( 'SMA_IT_CONNECT_HOST' );
		$connect = ( false === $connect ) ? '' : trim( $connect );
		if ( '' !== $connect ) {
			$ok = ( '::1' === $connect ) || preg_match( '/^127\.\d+\.\d+\.\d+$/', $connect );
			if ( ! $ok ) {
				throw new RuntimeException( "Refusing SMA_IT_CONNECT_HOST '{$connect}' (only ::1 or 127.x loopback literals)." );
			}
			$this->connect_host = $connect;
		} else {
			$this->connect_host = '';
		}
	}

	public function base_url() {
		return $this->base;
	}

	/**
	 * Resolve a path (starting with '/') or an absolute URL to a request URL,
	 * re-validating the host every single time.
	 *
	 * @param string $path_or_url Path starting with '/' or absolute URL.
	 * @return string Full URL.
	 */
	private function resolve( $path_or_url ) {
		if ( '' === $path_or_url ) {
			throw new RuntimeException( 'Empty request target.' );
		}
		if ( preg_match( '#^https?://#i', $path_or_url ) ) {
			// Absolute URL: must resolve to the same pinned host.
			$probe = sma_it_validate_base_url( $path_or_url );
			if ( parse_url( $probe, PHP_URL_HOST ) !== parse_url( $this->base, PHP_URL_HOST ) ) {
				throw new RuntimeException( "Refusing cross-host request target: {$path_or_url}" );
			}
			return sma_it_validate_base_url( $path_or_url );
		}
		if ( '/' !== $path_or_url[0] ) {
			throw new RuntimeException( "Request targets must be absolute paths (got: {$path_or_url})." );
		}
		return $this->base . $path_or_url;
	}

	/**
	 * Perform one HTTP request. Redirects are never followed.
	 *
	 * @param string $method HTTP method.
	 * @param string $path_or_url Absolute path or URL (same host only).
	 * @param array  $opts headers: string[]; body: string; cookies: name=>value; timeout: int
	 * @return SMA_IT_Response
	 */
	public function request( $method, $path_or_url, array $opts = array() ) {
		$url = $this->resolve( $path_or_url );

		$headers = isset( $opts['headers'] ) ? (array) $opts['headers'] : array();
		if ( ! empty( $opts['cookies'] ) ) {
			$jar = array();
			foreach ( (array) $opts['cookies'] as $k => $v ) {
				$jar[] = $k . '=' . $v;
			}
			$headers[] = 'Cookie: ' . implode( '; ', $jar );
		}

		$collected_headers = array();
		$body_sink         = '';

		$ch = curl_init();
		curl_setopt_array( $ch, array(
			CURLOPT_URL            => $url,
			CURLOPT_CUSTOMREQUEST  => strtoupper( $method ),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => false, // security: never auto-follow.
			CURLOPT_PROXY          => '',   // security: ambient HTTP(S)_PROXY must never re-route harness traffic.
			CURLOPT_HEADERFUNCTION => function ( $ch, $line ) use ( &$collected_headers ) {
				$trim = trim( $line );
				if ( '' !== $trim ) {
					$collected_headers[] = $trim;
				}
				return strlen( $line );
			},
			CURLOPT_WRITEFUNCTION  => function ( $ch, $chunk ) use ( &$body_sink ) {
				$body_sink .= $chunk;
				if ( strlen( $body_sink ) > 4 * 1024 * 1024 ) { // 4 MB hard cap.
					return -1;
				}
				return strlen( $chunk );
			},
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT        => isset( $opts['timeout'] ) ? (int) $opts['timeout'] : 30,
		) );

		if ( '' !== $this->connect_host ) {
			// Rewire the TCP connection to the loopback target while the URL
			// (Host header / TLS SNI) stays projects.test.
			$port = ( 0 !== (int) parse_url( $url, PHP_URL_PORT ) ) ? (string) (int) parse_url( $url, PHP_URL_PORT ) : ( 'https' === substr( $url, 0, 5 ) ? '443' : '80' );
			$host = ( ':' === substr( $this->connect_host, 0, 1 ) ) ? '[' . $this->connect_host . ']' : $this->connect_host;
			curl_setopt( $ch, CURLOPT_CONNECT_TO, array(
				'projects.test:' . $port . ':' . $host . ':' . $port,
			) );
		}

		if ( isset( $opts['body'] ) && '' !== $opts['body'] ) {
			curl_setopt( $ch, CURLOPT_POSTFIELDS, (string) $opts['body'] );
		}

		$raw_body = curl_exec( $ch );

		if ( false === $raw_body ) {
			$err    = curl_error( $ch );
			$errno  = curl_errno( $ch );
			curl_close( $ch );
			throw new RuntimeException( "HTTP transport failure for {$url}: [{$errno}] {$err}" );
		}

		// curl_exec returning non-false even for a >cap write means the cap
		// aborted the transfer (WRITEFUNCTION returned -1) — in that case
		// treat as transport failure.
		if ( strlen( $body_sink ) > 4 * 1024 * 1024 ) {
			curl_close( $ch );
			throw new RuntimeException( "HTTP response exceeded the 4 MB safety cap for {$url}" );
		}

		$status = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
		curl_close( $ch );

		// Byte safety: never echo full bodies into error paths below.
		return new SMA_IT_Response( $status, $collected_headers, $body_sink );
	}
}
