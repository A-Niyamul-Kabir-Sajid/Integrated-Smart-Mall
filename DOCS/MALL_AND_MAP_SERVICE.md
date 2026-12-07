# How Smart Mall and the map service communicate

Smart Mall knows **which shops belong to a mall**. The map service knows **where their entrances are and how to reach them**. The two apps exchange information over an HTTP API. For example, when a shop changes its opening hours, Smart Mall sends the update. When a visitor asks for directions to that shop, the map service calculates the route.

## When a visitor opens the map

```mermaid
sequenceDiagram
    actor V as Visitor's browser
    participant M as Smart Mall (8000)
    participant S as Map service (8100)
    V->>M: Open the mall's Map page
    M->>S: Request an embed link using the mall slug and API key
    S-->>M: Return a short-lived signed URL for the published map
    M-->>V: Return the page with the signed URL in an iframe
    V->>S: Load the map and request directions
    S-->>V: Show the map and route inside the mall page
```

The API key stays on the Smart Mall server. The browser receives a signed link that it can open from an allowed site. A visitor who scans a map QR code reaches the same mall page with the checkpoint selected as their starting position.

### Why the setup asks for a key and a website address

1. **May Smart Mall request this map?** The map service issues an API key and Smart Mall stores it on its server. Smart Mall sends that same key back when requesting an embed link. The key needs the `maps:read` permission and access to the requested map.
2. **May this website display the map?** The browser loads the signed link inside the visitor's Smart Mall page. Under **Allowed embed sites**, enter the address visitors use to open Smart Mall. Use `http://127.0.0.1:8000` locally or the public Smart Mall origin after deployment, such as `https://smartmall.example.com`. Enter one origin per line and omit page paths. Hosting the map service elsewhere does not change this value if Smart Mall stays at the same address.

The **Smart Mall mall ID** identifies whose data the service may sync. For example, a key with `shops:sync` is bound to the mall whose shops it manages. Viewing alone requires no mall ID in the key form.

## When a shop changes

1. Smart Mall saves the shop change. After the database commit, it queues a sync job for a mall with its own configured key.
2. The worker calls the map service with the shop ID, current details and version. An active shop is registered on eligible maps whose shop list the mall edits. A shop that becomes inactive is updated wherever it is already attached.
3. A map administrator links the shop to its physical entrance in the 3D editor. Later name and hours changes sync automatically. If the service is temporarily unavailable, the worker retries. The version prevents an older update from overwriting a newer one.

## How the apps know which mall and map to use

| Identifier | What it means | Where it is used |
| --- | --- | --- |
| Mall slug, such as `niagara-city-mall` | The public name in the mall URL | Smart Mall sends it when requesting the published map. The map's **Set mall** field uses this value. |
| Mall ID | The mall's database ID in Smart Mall | The **Smart Mall app mall id** field binds a shop-sync key to this mall. You can copy the ID from a mall admin URL such as `/admin/malls/{mall-id}/facilities`. |
| Map ID | One imported map in the map service | Identifies the specific map being edited or granted to a key. A mall can have draft maps and one published map at a time. |
| API key | The server credential issued by the map service | Authorizes access to selected maps. The key's permissions determine whether Smart Mall can display a map or also sync shops. |

## Connecting a new map

- **To edit it yourself**, sign in to the map service, upload the model and open its 3D editor. Your admin session authorizes these actions.
- **To show it in Smart Mall**, set the map's mall slug, grant the app's key access to the map with `maps:read`, and allow the Smart Mall site's origin. Publish when ready. Publishing a replacement map for the same mall returns the previous one to draft.
- **To connect a mall's key from the Smart Mall admin UI (recommended)**, create the API key in the map service (with `maps:read` and any sync permissions such as `shops:sync`, `facilities:sync`, `displays:sync` bound to the mall's Smart Mall ID, plus the Smart Mall origin under **Allowed embed sites**). Then in Smart Mall open **Account → Malls you administer → <your mall> → Administration → Map service** (or the **Map service connection** card at the top of **Map ads & signs**), paste the key, and click **Test and connect**. Smart Mall verifies the key from its server via `GET /api/v1/key`, encrypts and saves it for that mall, and applies it on the next map request and the next queued sync attempt without editing `.env`, clearing config, restarting workers, or redeploying. Use **Test connection**, **Replace key**, or **Disconnect** on the same screen.
- **To sync existing records**, give the mall's own key `shops:sync` (and `facilities:sync` / `displays:sync` as needed), bind it to the Smart Mall mall ID, and designate that mall as the map's shop editor. Keep the queue worker running for background updates. For shops, facilities, or displays that already exist, run `php artisan maps:register niagara-city-mall --only=shops` from the Smart Mall project root, substituting your mall's slug.

### Credential precedence, legacy `.env` fallback, and explicit disconnect

Smart Mall resolves each mall's map-service API key live at operation time against the configured `MAP_SERVICE_URL`:

1. **Saved UI key (highest priority):** When a mall administrator connects a key through the Smart Mall admin UI, that encrypted per-mall key takes priority for both visitor maps and background sync. Replacing it switches atomically after the candidate passes server-side verification; a failed or blank replacement leaves the working key active.
2. **Legacy `.env` fallback (unconfigured malls only):** A mall that has never been configured through the UI keeps using its per-mall entry in `MAP_SERVICE_KEYS` (`mall-id=key,…`), and falls back to `MAP_SERVICE_KEY` for visitor viewing only. The shared `MAP_SERVICE_KEY` never acquires authority to sync shops, facilities, or displays.
3. **Explicit UI disconnect:** Clicking **Disconnect** persists a disconnected state for that mall. Visitor maps show the standard unavailable state and background sync stops for that mall — including blocking any legacy `MAP_SERVICE_KEYS` or `MAP_SERVICE_KEY` fallback — until an administrator reconnects a key in the UI. Disconnecting or replacing a key in Smart Mall never revokes the key in the separate map service; revoke it on the map service's API keys page when it is no longer needed elsewhere.

For local setup and worked examples, see the [visitor map guide](../guide/TestByYourself/43_mall_map_embed_and_docs.md), the [shop sync guide](../guide/TestByYourself/54_shop_directory_sync.md), and the [per-mall API key management guide](../guide/TestByYourself/55_mall_map_service_api_key.md). The running map service also provides [API documentation](http://127.0.0.1:8100/docs).
