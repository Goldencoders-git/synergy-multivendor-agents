<?php
/**
 * Network assignment record value object (Phase 5).
 *
 * ONE promotion assignment of a marketplace product inside a commercial
 * network: the WEB KEY is the marketplace product id (WP product post id —
 * never a product title/display name per the approved rule). Enforced by
 * the owning service: (network root, product) may hold at most ONE active
 * assignment, and reassignment may only follow a previous END whose
 * outstanding state was resolved.
 *
 * @package SMA\Commercial\Shared
 */

namespace SMA\Commercial\Shared;

final class AssignmentRecord {

	/**
	 * @var int
	 */
	private $id;

	/**
	 * @var int Network root owner id (representative or marketer).
	 */
	private $rootId;

	/**
	 * @var int Vendor id authorizing this promotion.
	 */
	private $vendorId;

	/**
	 * @var int Marketplace product id (WP product post id).
	 */
	private $productId;

	/**
	 * @var int Authorizing agreement id.
	 */
	private $agreementId;

	/**
	 * @var string active|ended.
	 */
	private $status;

	/**
	 * @var string pending|resolved (outstanding orders/commissions gate).
	 */
	private $outstanding;

	/**
	 * @var int|null End timestamp.
	 */
	private $endedAt;

	/**
	 * @var int Creation timestamp.
	 */
	private $createdAt;

	/**
	 * @param int      $id
	 * @param int      $rootId
	 * @param int      $vendorId
	 * @param int      $productId
	 * @param int      $agreementId
	 * @param string   $status
	 * @param string   $outstanding
	 * @param int|null $endedAt
	 * @param int      $createdAt
	 */
	public function __construct( $id, $rootId, $vendorId, $productId, $agreementId, $status, $outstanding, $endedAt, $createdAt ) {
		$this->id          = (int) $id;
		$this->rootId      = (int) $rootId;
		$this->vendorId    = (int) $vendorId;
		$this->productId   = (int) $productId;
		$this->agreementId = (int) $agreementId;
		$this->status      = (string) $status;
		$this->outstanding = (string) $outstanding;
		$this->endedAt     = $endedAt !== null ? (int) $endedAt : null;
		$this->createdAt   = (int) $createdAt;
	}

	/**
	 * @return int
	 */
	public function id() {
		return $this->id;
	}

	/**
	 * @return int
	 */
	public function rootId() {
		return $this->rootId;
	}

	/**
	 * @return int
	 */
	public function vendorId() {
		return $this->vendorId;
	}

	/**
	 * @return int
	 */
	public function productId() {
		return $this->productId;
	}

	/**
	 * @return int
	 */
	public function agreementId() {
		return $this->agreementId;
	}

	/**
	 * @return string
	 */
	public function status() {
		return $this->status;
	}

	/**
	 * @return string
	 */
	public function outstanding() {
		return $this->outstanding;
	}

	/**
	 * @return int|null
	 */
	public function endedAt() {
		return $this->endedAt;
	}

	/**
	 * @return int
	 */
	public function createdAt() {
		return $this->createdAt;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toArray() {
		return [
			'id'          => $this->id,
			'root_id'     => $this->rootId,
			'vendor_id'   => $this->vendorId,
			'product_id'  => $this->productId,
			'agreement_id' => $this->agreementId,
			'status'      => $this->status,
			'outstanding' => $this->outstanding,
			'ended_at'    => $this->endedAt,
			'created_at'  => $this->createdAt,
		];
	}
}
