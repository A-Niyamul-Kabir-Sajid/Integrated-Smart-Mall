# 55 Per-mall map-service API key management

**Covers:** EPIC-15 / MapsNavigation & MallOwnerAdmin — per-mall map-service API key connection, verification, live rotation, disconnect, and fallback precedence
**Automated tests:** `tests/Feature/Modules/MallOwnerAdmin/MapServiceConnectionTest.php`, `map-service/tests/Feature/KeyCapabilityApiTest.php`, `map-service/tests/Feature/KeyMallLinkTest.php` (a map takes its mall from the key, step 7)
**Needs:** nothing else; this file is self-contained
**Time:** about 15 minutes

## What you are proving

A mall administrator can connect, test, replace, and disconnect their mall's map-service API key from the Smart Mall admin UI (on **Map service** and from **Map ads & signs**), without editing `.env`, clearing config, or restarting queue workers. Changes take effect immediately on the next visitor map request and the next queued sync job. Wrong-mall sync keys, invalid keys, blank replacements, and unauthorized accounts are refused safely without leaking secrets.

## Setup

Use a disposable local database and disposable test keys. Never run `migrate:fresh` against a database whose data you want to keep.

1. In the **map-service** folder (`map-service/`):
   - Ensure a clean disposable test map exists and is published with mall slug `niagara-city-mall`, or import the pilot sample:
     ```powershell
     php artisan migrate
     php artisan admin:create --email=mapadmin@demo.test --password=password
     php artisan serve --port=8100
     ```
   - Keep the map service running at <http://127.0.0.1:8100>.
2. In the **Smart Mall** project folder (in a second terminal):
   - Ensure `.env` sets `MAP_SERVICE_URL=http://127.0.0.1:8100` (leave `MAP_SERVICE_KEYS` empty to prove UI-only sync works!).
   - Run migrations (do not wipe an existing database unless you intentionally want a fresh demo seed):
     ```powershell
     php artisan migrate
     npm run build
     php artisan serve
     ```
   - Keep Smart Mall running at <http://127.0.0.1:8000>.
3. In a third terminal in the **Smart Mall** project folder, start ONE queue worker and **do not restart it** during key rotation:
   ```powershell
   php artisan queue:work --tries=6
   ```
4. Find Niagara City Mall's UUID and URLs (read-only):
   ```powershell
   php artisan tinker guide/TestByYourself/scripts/show-links.php
   ```
   Copy `MALL_ID` (the UUID of Niagara City Mall, e.g. `01a24c63-c05f-71dd-ae7c-ea0bd70741a5`) and note the demo mall admin account from the output (password `password`).

Accounts (password `password`), sign in at <http://127.0.0.1:8000/login>:
- **Mall admin:** `mall.admin@demo.test` (administers Niagara City Mall)
- **Customer:** `customer@demo.test` (no mall admin membership)
- **Map service admin** at <http://127.0.0.1:8100/login>: `mapadmin@demo.test` / `password`

### Create the disposable test keys in the map service

Sign in to <http://127.0.0.1:8100/admin/api-keys> as `mapadmin@demo.test` and create three disposable keys:

1. **`KEY_SYNC_1`**:
   - Recipient name: `Niagara Sync Test 1`
   - Map: Niagara City Mall's published map (also set Niagara City Mall's `MALL_ID` as the map's shop editor on <http://127.0.0.1:8100/admin/maps>)
   - Abilities: `maps:read`, `shops:sync`, `facilities:sync`, `displays:sync`
   - Smart Mall mall ID: `<MALL_ID>`
   - Allowed embed sites: `http://127.0.0.1:8000`
2. **`KEY_SYNC_2`**:
   - Same settings as `KEY_SYNC_1` with recipient name `Niagara Sync Test 2` (for testing live rotation).
3. **`KEY_WRONG_MALL`**:
   - Recipient name: `Other Mall Sync Key`
   - Map: same map (even shared!)
   - Abilities: `maps:read`, `shops:sync`
   - Smart Mall mall ID: `00000000-0000-0000-0000-000000000999`
   - Allowed embed sites: `http://127.0.0.1:8000`
4. **`KEY_READ_ONLY`**:
   - Recipient name: `Niagara Read Only`
   - Map: Niagara City Mall's published map
   - Abilities: `maps:read` only
   - Smart Mall mall ID: leave blank
   - Allowed embed sites: `http://127.0.0.1:8000`

## Steps

### 1. Open the Map service screen via the admin journey

1. Sign in at <http://127.0.0.1:8000/login> as `mall.admin@demo.test`.
2. Open <http://127.0.0.1:8000/account>, find **Malls you administer → Niagara City Mall**, and click **Administration**.
3. Click **Map service** in the left sidebar (under **Settings**) or in **Quick links** on the Overview dashboard. This opens `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-service`.
4. Also open `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-displays` (**Map ads & signs**).

**Expect:** Both screens show **Niagara City Mall**, the **Map service connection** card, current connection status, a password-style **Map service API key** field, and **Test and connect**. You never have to type the mall UUID or slug.

### 2. Connect a valid key and open the visitor map

1. On `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-service`, paste `KEY_SYNC_1` into **Map service API key** and click **Test and connect**.

**Expect:**
- Status changes to **Connected** and shows a safe masked identifier (`ism_...••••`), never the full key.
- Page shows **Verified for this mall**, the verified permissions (`maps:read`, `shops:sync`, `facilities:sync`, `displays:sync`), and **Key accepted. Visitor map is ready.**
- An **Open mall map** button links to <http://127.0.0.1:8000/malls/niagara-city-mall/map>.
- Opening <http://127.0.0.1:8000/malls/niagara-city-mall/map> loads the embedded map iframe and contains no raw API key in page source.

### 3. Test connection and blank/failed replacement safety

1. On `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-service`, click **Test connection**.
   - **Expect:** Succeeds with **Key accepted. Visitor map is ready.** and updates **Last verified**.
2. Leave **New map service API key** blank and click **Replace key**.
   - **Expect:** Validation message explains a blank field keeps the current key; the saved masked identifier stays `KEY_SYNC_1`'s prefix.
3. Paste `ism_invalidkey000000000000000000000000000000` into **New map service API key** and click **Replace key**.
   - **Expect:** Clear rejection message ("The map service rejected this API key. It may be invalid, expired, or revoked."), the input is empty (not re-filled), the raw bad key does not appear in HTML, and `KEY_SYNC_1` stays active.
4. Paste `KEY_WRONG_MALL` into **New map service API key** and click **Replace key**.
   - **Expect:** Refused because the key is bound to another mall in the map service; `KEY_SYNC_1` stays active.

### 4. Replace key live without restarting the queue worker

1. Keeping the **same** queue worker running in terminal 3, open `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-displays` (or `/map-service`).
2. Paste `KEY_SYNC_2` into **New map service API key** and click **Replace key**.
   - **Expect:** Masked identifier updates to `KEY_SYNC_2`'s prefix immediately.
3. Edit a shop's name or opening hours in Niagara City Mall (or add a facility on `http://127.0.0.1:8000/admin/malls/<MALL_ID>/facilities`).
4. Wait 2–3 seconds for the running queue worker to process the job, then check **Last used** on <http://127.0.0.1:8100/admin/api-keys>.

**Expect:** `KEY_SYNC_2`'s **Last used** timestamp updates and the change reaches the map service with zero `.env` edit, zero `config:clear`, and zero worker restart.

### 5. Test a valid read-only key

1. Replace the key with `KEY_READ_ONLY`.

**Expect:**
- Accepted and saved; shows **Read-only key (not bound to a mall)** and only `maps:read` under **Verified permissions**.
- Visitor map at <http://127.0.0.1:8000/malls/niagara-city-mall/map> still loads.
- Editing a shop does not fail the queue worker (`missing_ability` finishes cleanly without moving to `failed_jobs`).

### 6. Disconnect and verify fallback suppression

1. On `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-service`, read the disconnect warning (confirming the key stays active in the map service until revoked there) and click **Disconnect**.
2. Open <http://127.0.0.1:8000/malls/niagara-city-mall/map>.
3. Check <http://127.0.0.1:8100/admin/api-keys>.

**Expect:**
- Status changes to **Disconnected**; visitor map shows the standard unavailable message ("The map is not available right now. Please try again in a few minutes.") with no secret or internal error shown, even if `MAP_SERVICE_KEY` or `MAP_SERVICE_KEYS` is set in `.env`.
- On <http://127.0.0.1:8100/admin/api-keys>, `KEY_READ_ONLY` and `KEY_SYNC_2` remain active (not revoked remotely).
- Reconnecting with `KEY_SYNC_2` restores visitor maps and sync immediately.

### 7. A map takes its mall from the key (no typed slug)

1. As `mapadmin@demo.test` on <http://127.0.0.1:8100/admin/maps>, import any `.glb` scan (the **Import** form on the page) as `Key link check`, then open **Edit** on its row: under **Mall**, choose **No mall** and **Save**. Click **Publish**. The row now says **published** and **No mall**. Note which map is published for `niagara-city-mall` now (its row says "mall niagara-city-mall" and **published**).
2. On <http://127.0.0.1:8100/admin/api-keys> create a key `KEY_LINK`: Recipient name `Niagara Link Test`, Map **only** `Key link check`, Abilities `maps:read`, `shops:sync`, Smart Mall mall ID `<MALL_ID>`, Allowed embed sites `http://127.0.0.1:8000`. Copy the key.
3. On `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-service`, paste `KEY_LINK` into **New map service API key** and click **Replace key**, then click **Test connection**.

**Expect:** "Key accepted. Visitor map is ready." (not "No published map is available for this mall"). On <http://127.0.0.1:8100/admin/maps>, `Key link check` now says **published**, mall `niagara-city-mall`, without anyone typing it; the map that was published for `niagara-city-mall` before says **draft** (one published map per mall). Open **Edit** on any map: **Mall** is a list with **No mall** and `niagara-city-mall · key Niagara Link Test`, not a text box. <http://127.0.0.1:8000/malls/niagara-city-mall/map> shows `Key link check`.

4. Clean up: on <http://127.0.0.1:8100/admin/maps> publish the map that was published before (it takes `niagara-city-mall` back), reconnect `KEY_SYNC_2` on `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-service`, and revoke `KEY_LINK` on <http://127.0.0.1:8100/admin/api-keys>.

**Refused:** a map that already has a mall keeps it when a key of another mall connects (give `KEY_LINK` also a map of another mall and test again: that map's mall does not change), and a draft map linked this way stays a draft.

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| Guest (signed out) | `GET http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-service` | Redirect to `http://127.0.0.1:8000/login` |
| `customer@demo.test` | `GET http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-service` | `403 Forbidden` |
| Mall admin of another mall | `GET` / `POST` / `PUT` / `DELETE` on Niagara City Mall's `/map-service` URLs | `403 Forbidden`; nothing saved |
| `mall.admin@demo.test` | Connect `KEY_WRONG_MALL` (bound to another mall ID) to Niagara City Mall | Refused with wrong-mall error; current key preserved |
| `mall.admin@demo.test` | Submit blank replacement key | Validation error; existing working key stays active |
| `mall.admin@demo.test` | Submit invalid/revoked key while service is up, or test while map service is stopped | Clear distinction between rejected key (401) and unreachable/timed-out service; key never echoed in HTML or flashed to session |

## If something looks wrong

- **Map service not reachable:** Confirm <http://127.0.0.1:8100> is running and `MAP_SERVICE_URL=http://127.0.0.1:8100` in Smart Mall's `.env`.
- **Embed origin warning:** Confirm `http://127.0.0.1:8000` (exact scheme, host, and port, no trailing path) is listed under **Allowed embed sites** for that key in <http://127.0.0.1:8100/admin/api-keys>.
- **No published map:** On <http://127.0.0.1:8100/admin/api-keys> give the key the map, publish that map on <http://127.0.0.1:8100/admin/maps>, and click **Test connection** again: a map without a mall joins `niagara-city-mall` by itself. A map that already belongs to another mall keeps it; change it under **Mall** on the Maps page.
- **429 Too Many Requests:** Wait one minute before retrying.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
