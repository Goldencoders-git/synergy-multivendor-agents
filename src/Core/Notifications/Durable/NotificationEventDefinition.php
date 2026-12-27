<?php
/**
 * Immutable event definition (P9-API-04 / ER-14).
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class NotificationEventDefinition implements NotificationEventDefinitionInterface {

	/** @var string */
	private $name;
	/** @var string */
	private $version;
	/** @var string[] */
	private $schema;
	/** @var array<string, string> */
	private $classification;
	/** @var string */
	private $resolver;

	/**
	 * @param string[]              $schema
	 * @param array<string, string> $classification
	 */
	public function __construct( $name, $version, array $schema, array $classification, $resolver = 'default' ) {
		$this->name           = (string) $name;
		$this->version        = (string) $version;
		$this->schema         = array_values( array_map( 'strval', $schema ) );
		$this->classification = $classification;
		$this->resolver       = (string) $resolver;
	}

	public function name() {
		return $this->name;
	}

	public function version() {
		return $this->version;
	}

	public function payloadSchema() {
		return $this->schema;
	}

	public function defaultClassification() {
		return $this->classification;
	}

	public function recipientResolverKey() {
		return $this->resolver;
	}
}
