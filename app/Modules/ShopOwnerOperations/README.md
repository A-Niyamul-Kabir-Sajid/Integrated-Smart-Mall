# ShopOwnerOperations

Shop-owner workspace: authorized shop workflows that call the owning domain modules.

- Namespace: `App\Modules\ShopOwnerOperations`
- Jira: EPIC-10 Shop Owner Operations
- Requirements, business rules and ERD: [DOCS/modules/ShopOwnerOperations/README.md](../../../DOCS/modules/ShopOwnerOperations/README.md)
- Folder layout and coupling rules: [app/Modules/README.md](../README.md)

## Status

Implemented for EPIC-10. Progress is recorded in [DOCS/PROGRESS.md](../../../DOCS/PROGRESS.md) and the design in decision D-014 ([DOCS/DECISIONS.md](../../../DOCS/DECISIONS.md)).

- Owns (outside the ERD): shop applications, staff invitations and functions, stock and its ledger, orders, receipts, returns, promotions, support threads and maintenance requests.
- Orchestrates: `ShopService`, `MembershipService`, `CatalogueService`, `PurchaseService`, `VerificationCredentialService`; reads listings along foreign keys.
- Review verification keys (D-028): recording a counter sale (walk-in sales too) and handing over an order issue one key per line in the same transaction as the sale, the stock movement and the receipt. Staff see new keys once on the sale page with **Copy** and a QR code, and can give a line a new key; the buyer of a sale with a named customer finds the keys on the purchase page (`/account/purchases/{purchase}`).
- Access: `work-in-shop` for the catalogue and review inbox; `manage-shop` for profile, hours and staff; `shop-area-stock`, `shop-area-orders`, `shop-area-promotions`, `shop-area-support` and `shop-area-maintenance` (work function plus an active shop) for the rest.
- Console: `php artisan orders:expire-overdue` (scheduled daily).
