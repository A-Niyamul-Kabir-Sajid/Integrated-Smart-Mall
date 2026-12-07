# PurchaseVerification

Trusted purchase evidence, verification credentials and their redemption.

- Namespace: `App\Modules\PurchaseVerification`
- Jira: EPIC-06 Purchase Verification
- Requirements, business rules and ERD: [DOCS/modules/PurchaseVerification/README.md](../../../DOCS/modules/PurchaseVerification/README.md) (ERD domain 05)
- Folder layout and coupling rules: [app/Modules/README.md](../README.md)

## Status

EPIC-06 complete at the service layer: purchase records (ISM-66), credential lifecycle (ISM-68) and credential validation and redemption (ISM-71). The module has no routes of its own: ShopOwnerOperations records sales and order handovers and shows the keys (EPIC-10), and ReviewsModeration redeems a key while a review is written or verified (EPIC-07). Since D-028 people see a credential as the sale line's **review verification key**, issued automatically with every sale. Progress is recorded in [DOCS/PROGRESS.md](../../../DOCS/PROGRESS.md).

## Domain

```text
SHOP 1──* PURCHASE 1──* PURCHASE_ITEM 1──0..1 VERIFICATION_TOKEN 1──0..1 TOKEN_REDEMPTION
APP_USER 0..1──* PURCHASE (buyer)        SHOP_PRODUCT 1──* PURCHASE_ITEM
```

| Entity (ERD) | Table | Key rules |
|---|---|---|
| PURCHASE | `purchases` | Unique `(shop_id, external_receipt_ref)`; status draft/completed/voided/refunded; total equals the sum of its lines; buyer optional (walk-in sale). After recording, only the status may change (completed → voided or refunded) |
| PURCHASE_ITEM | `purchase_items` | Unique `(purchase_id, line_no)`; label, unit price, discount and line total are snapshots; the listing must belong to the sale's shop; never edited or deleted |
| VERIFICATION_TOKEN | `verification_tokens` | One per purchase line; found only by the SHA-256 digest of a 256-bit random secret; issuer, issue time, expiry, optional revocation. `buyer_secret` (D-028) keeps the secret encrypted with the application key for a sale with a named buyer only, until the key is used, revoked or the sale ends |
| TOKEN_REDEMPTION | `token_redemptions` | Primary key is the token id: the database accepts one successful claim per token |

## Services and contract

| Class | Does |
|---|---|
| `Services\PurchaseService` | Staff (`work-in-shop`) record a completed sale; amounts are computed and checked server-side, void or refund a sale (which also drops the buyer copies of its keys), list a shop's sales (staff only) and a customer's own purchases |
| `Services\VerificationCredentialService` | Issue one credential per line of a completed sale (default 90 days, at most one year), `issueForPurchase()` for every line without one (called when a sale or order handover is recorded), reissue (rotates the secret, restarts expiry, reactivates a revoked credential), revoke. The raw secret is returned once in `DTOs\IssuedCredentialData` and is never logged or audited; a named buyer's encrypted copy is the only stored form. `summariesForShop()` gives staff each line's `Enums\CredentialState` without secrets; `summariesForBuyer()` gives the named buyer the secret of each key that can still be used (`DTOs\CredentialSummaryData`) |
| `Services\CredentialSecrets` | Generates `ismv_` + 43 URL-safe characters from `random_bytes(32)`; digests and format check |
| `Contracts\PurchaseVerifier` → `Services\TokenVerificationService` | `checkEligibility()` (does not consume), `redeem()` (atomic, once) and `redeemedTokenIdsForPurchase()` for ReviewsModeration |
| `Events\PurchaseStatusChanged` | Dispatched after a sale is voided or refunded; ReviewsModeration revokes the verified badge of the reviews it backed |

### Verification rules (ISM-71)

Checked in this order; the first failure is returned as `Enums\VerificationFailure`, and `redeem()` throws `BusinessRuleViolation` with rule `verification.<failure>`:

1. The customer account is active (`customer_not_allowed`).
2. The text looks like a secret and its digest matches a credential, and the sale's named buyer (if any) is this customer. Otherwise `unknown_credential`, the same answer for unknown, malformed and someone else's credentials. A walk-in sale (no buyer) goes to the first valid holder.
3. If a listing id is given it must be the credential's listing (`wrong_scope`).
4. Not already redeemed (`already_redeemed`), not revoked (`revoked`), sale still completed (`purchase_not_completed`), not expired (`expired`).

Redemption runs in one transaction that locks the token row, inserts the redemption and clears the buyer copy. Two simultaneous requests: one wins, the other gets `already_redeemed` (the redemption primary key is the backstop if the lock is bypassed). A redeemed credential stays verified after it expires and can no longer be reissued or revoked.

### Using it from another module

```php
$result = app(PurchaseVerifier::class)->redeem($user->getKey(), $secretFromForm, $listing->getKey());
// $result->shopProductId, ->purchaseItemId, ->redeemedAt; throws BusinessRuleViolation otherwise.
```

## Security notes

- Keep the secret out of URLs and logs where practical; the audit logger already redacts keys that look like secrets, and credential audit entries carry ids only. The key's QR code puts it after `#` in the review page address, a part browsers never send to the server.
- Redemption through the review pages is rate-limited (`throttle:review-submissions`): a leaked unbound (walk-in) credential is claimable by whoever presents it first.
- The buyer copy is readable by anyone holding the database and the application key, but only the named buyer can redeem a bound key, so the copy does not widen who can use it. Rotating the application key makes old copies unreadable; the shop then issues a new key.
- A verification QR is distinct from the public navigation QR codes of MapsNavigation.

## Limitations

- No routes or screens in this module: ShopOwnerOperations shows and issues keys, ReviewsModeration redeems them through the contract.
- Order reservations do not hold stock: availability is checked when an order is placed and the stock is taken out, with a refusal when it no longer suffices, when the order is handed over (ShopOwnerOperations).
- Orders, reservations, returns and rewards stay out of scope (C-02). Refunds are a status change only: no partial refund amounts.
- Verified shop or mall reviews (C-03) are not supported: a credential verifies one purchased listing.
- Amounts are single-currency per sale (a sale's lines must share one currency) and use two decimals.
