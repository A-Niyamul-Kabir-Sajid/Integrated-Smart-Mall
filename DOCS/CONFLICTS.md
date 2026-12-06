# Conflicts and unresolved questions

## Resolved for documentation organization

| Issue | Resolution and basis |
|---|---|
| Scaffold mandates 12 source modules; current app has 13 | Latest explicit user folder names govern code. Keep 12 sections as feature groupings and map their contents. |
| Old project guide has 12 shorthand module folders and folds parking into platform | Current map provides 13 exact names, including ParkingFacilities. Archived placeholders are not active guides. |
| Old docs say framework is unselected/uninstalled | Laravel already exists at root; legacy stack suggestions are historical. |
| Multiple entry points claim to be canonical | DOCS/00_START_HERE.md is the current entry point; references preserve detail and archive preserves superseded instructions. |
| Import script claims safe no-overwrite behavior | Its database/views/scaffold copying uses Force and can create more copies. Archived; not run. Sources are linked directly. |
| WebAR early versus late build sequence | Early feasibility experiments; integrate only after evidence. See build order. |

## Resolve before the affected feature or migration

| ID | Question / competing sources | Required action |
|---|---|---|
| C-01 | Functional scaffold assigns credentials to platform, products to shop operations and mall records to admin; ERD gives distinct data owners | Use current module routing for planning, then confirm a precise service/table mapping against ERD ownership before persistence work. Do not copy historical Mxx ownership into PHP namespaces. |
| C-02 | Catalogue includes orders/reservations/returns/rewards; ERD purchase scope is trusted completed-sale evidence | **Partly resolved 2026-11-14 by D-014:** orders, reservations, click-and-collect, receipts, returns and exchanges are ShopOwnerOperations tables that feed the existing sale record; no payments, delivery or rewards. PurchaseVerification stays the evidence store. |
| C-03 | Catalogue broadly describes verified reviews; ERD allows verification only for product-listing reviews | Confirm entitlement policy before verified shop/mall reviews or per-purchase review uniqueness changes. Preserve existing baseline meanwhile. |
| C-04 | Broad parking/events/cases/leases/notifications requirements exceed the nine-domain ERD | Define records, ownership and integrations when requested; reuse existing FACILITY/map records where appropriate. No new table inferred here. Shop promotions, customer support threads and maintenance requests were defined by D-014 (2026-11-14); announcements, complaints against the mall and maintenance work orders were defined by D-015 (2026-11-14); ads and signs shown on the map (display content, edited by mall administrators and placed in the 3D editor) were defined by D-033 (2026-12-07); leases, dues, advertising sales, billing and campaigns, and role administration remain open. |
| C-05 | Default Laravel User/auth/session files versus logical APP_USER/AUTH_SESSION | **Resolved 2026-11-03 by D-008:** `users` is the physical APP_USER; Laravel database sessions replace AUTH_SESSION. |
| C-06 | Shared product definitions versus shop-owned catalogue curation | **Resolved 2026-11-03 by D-011:** shared products, shop-owned listings, shared details editable by the sole lister or the mall administrator. |
| C-07 | QR start point and requested WebAR versus unvalidated continuous localization | **Partly resolved 2026-11-21 by D-019:** WebXR AR guidance on Android Chrome only; iPhone and every other browser get the 2D map; alignment by holding the phone to a QR code on a known pillar face, with re-alignment at later codes. Still open: measure the alignment and drift error on site (ISM-65) before claiming accuracy. QR start points, routes and the 2D embedded map are built (D-021). AR directions are built (2026-11-25, D-023): the phone lines up at any code by camera or by holding it to the code, and again after a lift. The accuracy table of manual check 46 is still to be filled in on site. |
| C-08 | Nine-week roadmap and nine-month horizon, unfinished PRD, no acceptance matrix | Confirm milestone scope/dates and measurable criteria before claiming a delivery schedule. |
| C-09 | Forecasts, RAG, live parking and integrations lack final data/provider/evaluation choices | Record data provenance, permissions, baselines and prototype limits before implementation claims. **RAG resolved 2026-11-17 by D-018** (PostgreSQL full-text and trigram retrieval over public records, Gemini with a template fallback, evaluation set); the forecast prototype is recorded in D-017. Live parking and external integrations stay open. |

Read [ERD open decisions](references/erd/DOC/03-database/OPEN-DECISIONS.md), [functional contracts](references/functional/DOC/integration/CONTRACTS.md), [full catalogue](references/functional/DOC/project/FEATURE_CATALOGUE.md) and [historical context](references/functional/DOC/project/PROJECT_CONTEXT.md) for details. Retention durations and additional schema assumptions remain open there.

These are targeted implementation questions, not reasons to stop unrelated work. Document explicit resolutions in DECISIONS.md before changing the affected semantics.
