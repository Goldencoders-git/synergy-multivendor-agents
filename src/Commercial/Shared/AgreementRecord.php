<?php
/**
 * Commercial record value object (Phase 5).
 *
 * ONE immutable, structured read of an agreement record across the three
 * commercial categories. Identity + category + terms only: never content
 * beyond the contractual terms the owners registered, never an event
 * payload, never personal data beyond the user ids that ARE the identity
 * model of this domain.
 *
 * @package SMA\Commercial\Shared
 */

namespace SMA\Commercial\Shared;

final class AgreementRecord {

	/**
	 * @var int
	 */
	private $id;

	/**
	 * @var string One of AgreementVocabulary::CATEGORIES.
	 */
	private $category;

	/**
	 * @var int Vendor (managing seller) id — the legacy authorization model:
	 *          a user holding the seller gate.
	 */
	private $vendorId;

	/**
	 * @var int The commercial party (representative / affiliate / marketer).
	 */
	private $partyId;

	/**
	 * @var int Representative sponsor id (marketer agreements) or 0.
	 */
	private $sponsorId;

	/**
	 * @var string Status (AgreementVocabulary statuses).
	 */
	private $status;

	/**
	 * @var string Sponsor type for marketer agreements (vendor|representative) or ''.
	 */
	private $sponsorType;

	/**
	 * @var array<string, mixed> Validated terms map (payer, commission_mode,
	 *      commission_type, commission_amount, eligible_products,
	 *      wholesale_prices, min_order_quantities, restriction_tokens,
	 *      subordinate_commission_payer). Representation only.
	 */
	private $terms;

	/**
	 * @var int|null Validity window.
	 */
	private $validFrom;

	/**
	 * @var int|null
	 */
	private $validTo;

	/**
	 * @var int Creation timestamp (gateway clock).
	 */
	private $createdAt;

	/**
	 * @var array<int, array<string, scalar>> Append-only history.
	 */
	private $history;

	/**
	 * @param int                       $id
	 * @param string                    $category
	 * @param int                       $vendorId
	 * @param int                       $partyId
	 * @param int                       $sponsorId
	 * @param string                    $sponsorType
	 * @param string                    $status
	 * @param array<string, mixed>      $terms
	 * @param int|null                  $validFrom
	 * @param int|null                  $validTo
	 * @param int                       $createdAt
	 * @param array<int, array<string, scalar>> $history
	 */
	public function __construct(
		$id,
		$category,
		$vendorId,
		$partyId,
		$sponsorId,
		$sponsorType,
		$status,
		array $terms,
		$validFrom,
		$validTo,
		$createdAt,
		array $history
	) {
		$this->id          = (int) $id;
		$this->category    = (string) $category;
		$this->vendorId    = (int) $vendorId;
		$this->partyId     = (int) $partyId;
		$this->sponsorId   = (int) $sponsorId;
		$this->sponsorType = (string) $sponsorType;
		$this->status      = (string) $status;
		$this->terms       = $terms;
		$this->validFrom   = $validFrom !== null ? (int) $validFrom : null;
		$this->validTo     = $validTo !== null ? (int) $validTo : null;
		$this->createdAt   = (int) $createdAt;
		$this->history     = $history;
	}

	/**
	 * @return int
	 */
	public function id() {
		return $this->id;
	}

	/**
	 * @return string
	 */
	public function category() {
		return $this->category;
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
	public function partyId() {
		return $this->partyId;
	}

	/**
	 * @return int
	 */
	public function sponsorId() {
		return $this->sponsorId;
	}

	/**
	 * @return string
	 */
	public function sponsorType() {
		return $this->sponsorType;
	}

	/**
	 * @return string
	 */
	public function status() {
		return $this->status;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function terms() {
		return $this->terms;
	}

	/**
	 * @return int|null
	 */
	public function validFrom() {
		return $this->validFrom;
	}

	/**
	 * @return int|null
	 */
	public function validTo() {
		return $this->validTo;
	}

	/**
	 * @return int
	 */
	public function createdAt() {
		return $this->createdAt;
	}

	/**
	 * @return array<int, array<string, scalar>>
	 */
	public function history() {
		return $this->history;
	}

	/**
	 * Stable, scrub-safe wire shape (ids, statuses, approved terms only).
	 *
	 * @return array<string, mixed>
	 */
	public function toArray() {
		return [
			'id'           => $this->id,
			'category'     => $this->category,
			'vendor_id'    => $this->vendorId,
			'party_id'     => $this->partyId,
			'sponsor_id'   => $this->sponsorId,
			'sponsor_type' => $this->sponsorType,
			'status'       => $this->status,
			'terms'        => $this->terms,
			'valid_from'   => $this->validFrom,
			'valid_to'     => $this->validTo,
			'created_at'   => $this->createdAt,
			'history'      => $this->history,
		];
	}
}
