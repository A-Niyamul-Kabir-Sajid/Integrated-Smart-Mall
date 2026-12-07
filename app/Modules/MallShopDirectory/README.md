# MallShopDirectory

Malls, floors, shop categories, shops, shop units, opening hours and facilities; customer discovery of shops.

- Namespace: `App\Modules\MallShopDirectory`
- Jira: EPIC-03 Mall & Shop Directory
- Requirements, business rules and ERD: [DOCS/modules/MallShopDirectory/README.md](../../../DOCS/modules/MallShopDirectory/README.md) (ERD domain 02)
- Folder layout and coupling rules: [app/Modules/README.md](../README.md)

## Status

Implemented: data layer (3.2 to 3.5), customer directory, search and shop pages (3.6 to 3.8), contracts (3.9). Progress is recorded in [DOCS/PROGRESS.md](../../../DOCS/PROGRESS.md).

## Domain

```text
MALL 1──* FLOOR 1──* SHOP_UNIT *──1 SHOP *──1 SHOP_CATEGORY (parent: SHOP_CATEGORY, acyclic)
  │                                    │
  └──────────────* SHOP ───────────────┘── 1──* SHOP_OPENING_HOUR
FLOOR 1──* FACILITY
```

| Entity (ERD) | Table | Key rules |
|---|---|---|
| MALL | `malls` | Unique `slug`; IANA `timezone` (e.g. Asia/Dhaka); status draft, active or archived |
| FLOOR | `floors` | Unique `(mall_id, code)`; `sort_order` is display order only; status active or archived |
| SHOP_CATEGORY | `shop_categories` | Unique `slug`; optional parent; the parent chain must stay acyclic |
| SHOP | `shops` | One business in one mall; unique `(mall_id, slug)`; status draft, active, closed or archived. `opening_schedule` (ISM-197, D-032): its hours in the format shared with the map service (`Services\ShopSchedule`): null for no hours (closed), `always`, `once`, `daily`, `weekly` or `per_day`, up to four intervals a day. `directory_version` grows with every change of name, unit codes, hours or status |
| SHOP_UNIT | `shop_units` | Unique `(floor_id, unit_code)`; the floor must belong to the shop's mall; positive area when given |
| SHOP_OPENING_HOUR | `shop_opening_hours` | **Kept, no longer read or written (ISM-197):** the weekly hours saved before `opening_schedule`, which converted them. Key `(shop_id, weekday, interval_no)`; ISO weekday 1–7; intervals on a day never overlap; no interval means closed; overnight via `closes_next_day`; equal times with `closes_next_day` mean 24 hours |
| FACILITY | `facilities` | Washroom, prayer room, information desk, exit, ATM, lift or other on one active floor, with an optional location note (D-013); written by `FacilityService`, screens in ParkingFacilities (EPIC-09) |

Rules a foreign key cannot express (unit floor in the shop's mall, acyclic categories, non-overlapping intervals) are enforced by this module's services and reported with `BusinessRuleViolation`.

### Lifecycle

- Customers see only **active** malls and **active or closed** shops; drafts are visible to their owners and mall administrators only.
- A mall has at most `ShopService::MAX_LISTED_SHOPS_PER_MALL` (16) listed (active or closed) shops, the shop spaces of its indoor map (ISM-202). `changeStatus` refuses a shop that would become listed beyond that (`shop.mall_full`), so approving an application or activating a draft is refused; drafts and archived shops are not counted, and a listed shop may still close, reopen or be archived.
- Archive instead of delete: archived shops, units, floors and malls stay referenced by listings, reviews and history.
- Opening hours are local times interpreted in the mall's timezone. A weekly day off is a day without hours; a closure on one date is made by the mall's administrators suspending the shop (status closed, so no hours) and reactivating it; a one-time schedule opens a shop only on given dates. A closing time before the opening time runs past midnight; touching intervals read as one stretch.
- After a change of name, unit codes, hours or status commits, `Events\ShopDirectoryChanged(shopId, mallId, version)` is dispatched; MapsNavigation sends the shop to the map service.
- Facilities (ISM-94, D-033): `FacilityService` saves each create or change in one transaction and raises `facilities.directory_version`; after the commit `Events\FacilityDirectoryChanged(facilityId, mallId, version)` is dispatched and MapsNavigation registers the facility with the mall's maps.

## Provided to other modules

| Consumer | Needs from the directory |
|---|---|
| AccountsAccess | `mall_id` for MALL_MEMBERSHIP, `shop_id` for SHOP_MEMBERSHIP |
| ProductsCatalogue | `shop_id` for SHOP_PRODUCT; whether a shop is active (only active shops sell) |
| MapsNavigation | `floor_id` for floor maps and nodes, `shop_unit_id` for SHOP_ENTRANCE, `facility_id` for FACILITY_ANCHOR, the mall boundary for map versions |
| ShopOwnerOperations, MallOwnerAdmin | Shop profile, units, hours and status changes through this module's services |
| ParkingFacilities | Facilities and floors |

Reads go through `Contracts\DirectoryLookup` (bound to `Services\DirectoryLookupService`):

| Method | Promise | Used by |
|---|---|---|
| `activeMallBySlug(slug)` | Active malls only; null otherwise | All public pages |
| `shop(id)` | Any status | ShopOwnerOperations, MallOwnerAdmin |
| `isShopOperational(id)` | True only for active shops | ProductsCatalogue (who may sell) |
| `listedShopIds(mallId)` | Active and closed shops of the mall | ProductsCatalogue (public search scope) |
| `floorsOf(mallId)` | Active floors in display order | MapsNavigation |
| `locationsOf(shopId)` | Non-archived units with their floor loaded | MapsNavigation (entrances) |
| `mapDetails(shopId)` | Mall id, name, current unit codes, schedule (null unless active), the mall's time zone, directory version, whether it is active | MapsNavigation (shop sync, ISM-197) |
| `facilityMapDetails(facilityId)`, `mapFacilityIds(mallId)` | A facility's mall id, name, type, floor code, step-free, status, location note and directory version; the mall's facilities that are not archived | MapsNavigation (facility sync, ISM-94) |

Writes go through `ShopService`, `MallService`, `FloorService` and `FacilityService` (which also finds customer-visible facilities by type, floor, step-free and open status). `ShopStatusChanged` is dispatched after commit whenever a shop changes status.
