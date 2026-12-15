@extends('layouts.app', ['title' => 'API documentation'])

@section('content')
<style>
    .docs h2 { font-size:18px; margin:28px 0 10px; padding-top:8px; border-top:1px solid var(--line); }
    .docs h3 { font-size:15px; margin:18px 0 8px; }
    .docs pre { background:var(--bg); border:1px solid var(--line); border-radius:8px; padding:12px; overflow-x:auto; font:13px/1.5 ui-monospace,SFMono-Regular,Consolas,monospace; white-space:pre; }
    .docs pre code { background:none; padding:0; }
    .docs nav.toc { display:flex; flex-wrap:wrap; gap:6px 14px; }
    .docs nav.toc a, .docs a { color:var(--accent); }
    .docs td code { white-space:nowrap; }
    .docs ul { padding-left:20px; }
    .docs li { margin:4px 0; }
    .method { display:inline-block; min-width:52px; font-weight:700; font-size:12px; }
</style>
<div class="docs">
<h1>ISM Map Service API</h1>
<p class="lead">Indoor maps of the malls, routes between shops and facilities, QR start points, an embeddable map window and AR directions on Android phones. The Smart Mall app is the first client. Base address: <code>{{ $base }}</code></p>

<nav class="toc card" aria-label="Contents">
    <a href="#start">Getting started</a>
    <a href="#auth">Keys and abilities</a>
    <a href="#endpoints">Endpoints</a>
    <a href="#places">Places</a>
    <a href="#routes">Routes</a>
    <a href="#distances">Distances</a>
    <a href="#checkpoints">QR checkpoints</a>
    <a href="#embed">Embedded map</a>
    <a href="#messages">Embed messages</a>
    <a href="#ar">AR directions</a>
    <a href="#closures">Closures</a>
    <a href="#shops">Shops (shops:sync)</a>
    <a href="#facilities">Facilities (facilities:sync)</a>
    <a href="#displays">Ads and signs (displays:sync)</a>
    <a href="#errors">Errors and limits</a>
    <a href="#frame">Coordinates</a>
</nav>

<h2 id="start">Getting started</h2>
<ol>
    <li>An administrator of this service imports a map (a <code>.glb</code> scan on the Maps page, or a Blender package with <code>php artisan map:import</code>), sets its <b>mall</b> to the Smart Mall app's mall slug (for example <code>kuet-city-mall</code>) and publishes it. A mall has at most one published map; publishing a new one replaces the old one at once.</li>
    <li>The administrator creates an <b>API key</b> for your mall on the API keys page, with the maps it may use, the abilities it needs and the web origins allowed to show the embedded map (for example <code>http://127.0.0.1:8000</code>). The key is shown once.</li>
    <li>Your server keeps the key (never put it in a web page) and calls this API. To show the map to a visitor, your server asks for an <a href="#embed">embed link</a> and puts it in an <code>&lt;iframe&gt;</code>.</li>
</ol>
<pre><code>curl -H "Authorization: Bearer ism_..." {{ $base }}/malls/kuet-city-mall</code></pre>

<h2 id="auth">Keys and abilities</h2>
<p>Send the key as <code>Authorization: Bearer ism_...</code> or <code>X-Api-Key: ism_...</code>. The key is checked before anything else, so a wrong key learns nothing about which maps exist. Only published maps are visible, and only those given to your key: any other map answers 404 as if it did not exist. Several keys can be given the same map; they all read the same map, navigation and places. Changing a key's name, maps, abilities or expiry on the API keys page keeps the same key.</p>
<x-scroll-table label="API key abilities">
    <thead><tr><th>Ability</th><th>Allows</th></tr></thead>
    <tbody>
    @foreach ($abilities as $ability => $description)
        <tr><td><code>{{ $ability }}</code></td><td>{{ $description }}@if ($ability === 'maps:read'), routes, QR scans and embed links @endif</td></tr>
    @endforeach
    </tbody>
</x-scroll-table>

<h2 id="endpoints">Endpoints</h2>
<x-scroll-table label="API endpoints">
    <thead><tr><th>Request</th><th>Ability</th><th>Answer</th></tr></thead>
    <tbody>
        <tr><td><span class="method">GET</span><code>/key</code></td><td>any active key</td><td>The calling key's own metadata (<code>prefix</code>, <code>name</code>, <code>mall_id</code>, <code>abilities</code>, <code>allowed_origins</code>, <code>expires_at</code>, map scope and editable-map count); with <code>?mall_ref=&lt;slug&gt;</code>, visitor-map readiness for maps this key may access</td></tr>
        <tr><td><span class="method">GET</span><code>/malls/{mall}</code></td><td><code>maps:read</code></td><td>The mall's published map (<code>id</code>, <code>name</code>, <code>floor_codes</code>, <code>stats</code>) and its <code>places</code>: floors, units, facilities, facility types, end points, QR codes</td></tr>
        <tr><td><span class="method">GET POST</span><code>/malls/{mall}/routes</code></td><td><code>maps:read</code></td><td>A <a href="#routes">route</a> on the mall's published map</td></tr>
        <tr><td><span class="method">GET POST</span><code>/malls/{mall}/distances</code></td><td><code>maps:read</code></td><td>Walking <a href="#distances">distances</a> from one place to up to 50 places at once</td></tr>
        <tr><td><span class="method">GET</span><code>/checkpoints/{slug}</code></td><td><code>maps:read</code></td><td>Where a scanned <a href="#checkpoints">QR code</a> puts the visitor</td></tr>
        <tr><td><span class="method">POST</span><code>/embed-links</code></td><td><code>maps:read</code></td><td>A signed link for the <a href="#embed">embedded map</a> (201); accepts optional <code>hidden_floors</code> (floor codes hidden from visitors in 2D, 3D, routes and AR)</td></tr>
        <tr><td><span class="method">POST</span><code>/viewer-links</code></td><td>mall-bound write/sync key</td><td>A short-lived signed link that opens the 3D ISM Map Viewer (<code>/viewer/index.html?map=&lt;id&gt;</code>) scoped strictly to one map this mall may configure (201)</td></tr>
        <tr><td><span class="method">GET</span><code>/maps</code></td><td><code>maps:read</code></td><td>Every published map</td></tr>
        <tr><td><span class="method">GET</span><code>/maps/{id}</code></td><td><code>maps:read</code></td><td>The whole map package with signed file links (<code>file_urls</code>, valid {{ $fileMinutes }} minutes)</td></tr>
        <tr><td><span class="method">GET</span><code>/maps/{id}/places</code></td><td><code>maps:read</code></td><td>The <a href="#places">places</a> of one map</td></tr>
        <tr><td><span class="method">GET POST</span><code>/maps/{id}/routes</code></td><td><code>maps:read</code></td><td>A route on one map</td></tr>
        <tr><td><span class="method">GET POST</span><code>/maps/{id}/distances</code></td><td><code>maps:read</code></td><td>Distances on one map</td></tr>
        <tr><td><span class="method">GET</span><code>/maps/{id}/closures</code></td><td><code>maps:read</code></td><td>Walkways closed now</td></tr>
        <tr><td><span class="method">PATCH</span><code>/maps/{id}/edges</code></td><td><code>graph:write</code></td><td>Close or reopen a walkway (<a href="#closures">closures</a>)</td></tr>
        <tr><td><span class="method">GET</span><code>/maps/{id}/annotations</code></td><td><code>maps:read</code></td><td>Shop signs and advertisements placed in 3D, each with <code>node_code</code>, the node of its floor it is tied to (route to it with <code>node:&lt;code&gt;</code>), and <code>hidden</code>, <code>schedule</code>, <code>when_closed</code> and <code>availability</code> (what visitors see now); filters <code>floor</code>, <code>unit_code</code>, <code>kind</code>; only what visitors see now unless <code>all=1</code></td></tr>
        <tr><td><span class="method">POST PUT DELETE</span><code>/maps/{id}/annotations[/{code}]</code></td><td><code>annotations:write</code></td><td>Create, change or delete a sign or advertisement</td></tr>
        <tr><td><span class="method">GET</span><code>/maps/{map}/shops</code></td><td><code>shops:sync</code></td><td>The <a href="#shops">shops</a> attached to the map, with their entrances there, and <code>editor_mall_id</code>, the mall that edits them</td></tr>
        <tr><td><span class="method">GET</span><code>/maps/{map}/entrances</code></td><td><code>shops:sync</code></td><td>Every shop entrance of the map and the shop it is assigned to</td></tr>
        <tr><td><span class="method">PUT DELETE</span><code>/maps/{map}/shops/{shopId}</code></td><td><code>shops:sync</code></td><td>Attach a shop (201 the first time, 200 after) or detach it (204; 409 while entrances are assigned)</td></tr>
        <tr><td><span class="method">PUT DELETE</span><code>/maps/{map}/entrances/{node}/shop</code></td><td><code>shops:sync</code></td><td>Assign an entrance to an attached shop, or clear it</td></tr>
        <tr><td><span class="method">PUT</span><code>/shops/{shopId}</code></td><td><code>shops:sync</code></td><td>Register a shop: its details, attached to every map of the key that its mall edits, except maps it was detached from (safe to repeat)</td></tr>
        <tr><td><span class="method">GET</span><code>/maps/{map}/facilities</code></td><td><code>facilities:sync</code></td><td>The <a href="#facilities">facilities</a> listed on the map, each with <code>placement</code> (<code>placed</code>, <code>not_placed</code> or <code>moved</code>) and <code>node_code</code></td></tr>
        <tr><td><span class="method">PUT</span><code>/facilities/{facilityId}</code></td><td><code>facilities:sync</code></td><td>Register a facility: its details, listed on every map of the key that its mall edits (safe to repeat)</td></tr>
        <tr><td><span class="method">PUT DELETE</span><code>/maps/{map}/facilities/{facilityId}</code></td><td><code>facilities:sync</code></td><td>List a facility on this map explicitly (201, then 200) or take it off (204; 409 <code>still_linked</code> while it is placed)</td></tr>
        <tr><td><span class="method">GET</span><code>/maps/{map}/displays</code></td><td><code>displays:sync</code></td><td>The <a href="#displays">ads and signs</a> listed on the map, each with <code>placement</code> (<code>placed</code> or <code>not_placed</code>) and <code>annotation_id</code></td></tr>
        <tr><td><span class="method">PUT DELETE</span><code>/displays/{displayId}</code></td><td><code>displays:sync</code></td><td>Register an ad or sign: its content, listed on every map of the key that its mall edits (safe to repeat); or remove it from every map (204)</td></tr>
        <tr><td><span class="method">PUT DELETE</span><code>/maps/{map}/displays/{displayId}</code></td><td><code>displays:sync</code></td><td>List an ad or sign on this map explicitly (201, then 200) or take it off (204; 409 <code>still_placed</code> while it is placed)</td></tr>
        <tr><td><span class="method">PATCH</span><code>/shops/{shopId}</code></td><td><code>shops:sync</code></td><td>New name, codes and opening schedule for every map of the key where the shop is attached</td></tr>
    </tbody>
</x-scroll-table>

<h2 id="places">Places</h2>
<p>Starts and destinations are written <code>kind:value</code>. The places endpoints list them with this form in <code>place</code>.</p>
<x-scroll-table label="Route places">
    <thead><tr><th>Place</th><th>Means</th></tr></thead>
    <tbody>
        <tr><td><code>checkpoint:&lt;slug&gt;</code></td><td>Where the visitor stands at a scanned QR code (the slug printed in the code)</td></tr>
        <tr><td><code>unit:G-101</code></td><td>A shop by its unit code in the Smart Mall app; the nearest of its doors is used. Doors assigned to a synced shop that has this code count too.</td></tr>
        <tr><td><code>shop:&lt;shop id&gt;</code></td><td>A Smart Mall app shop by its stable id: the nearest of the doors assigned to it. Places list them under <code>shops</code> with the synced <code>name</code>, <code>codes</code>, <code>hours</code> and <code>open_now</code>.</td></tr>
        <tr><td><code>facility:Toilets G</code></td><td>One facility by name</td></tr>
        <tr><td><code>facility-type:toilet</code></td><td>The nearest facility of that type that is open</td></tr>
        <tr><td><code>facility-id:f-0001</code></td><td>A <a href="#facilities">Smart Mall app facility</a> by its stable id, while it is placed on its floor (422 <code>closed</code> while it is temporarily closed). Places list it under <code>facilities</code> with <code>facility_id</code> and <code>is_accessible</code>; <code>facility:</code> and <code>facility-type:</code> include it when it is open</td></tr>
        <tr><td><code>point:k7m2x9q4ab</code></td><td>A point an administrator added (a node, shop entrance, facility or QR code); the unique key is shown on the map's Points and paths page and in the 3D editor, and stays the same for new map versions of the mall. Places list them under <code>end_points</code> with their <code>kind</code>.</td></tr>
        <tr><td><code>node:G-N0001</code></td><td>One point of the navigation graph</td></tr>
    </tbody>
</x-scroll-table>

<h2 id="routes">Routes</h2>
<p>Parameters (query string or JSON body):</p>
<ul>
    <li><code>from</code> (required): a place.</li>
    <li><code>to</code> (required): a place, or a list of up to 10 places visited in order.</li>
    <li><code>step_free</code>: <code>true</code> avoids stairs and escalators (lifts and ramps only).</li>
    <li><code>cost</code>: <code>time</code> (default, fastest) or <code>distance</code> (shortest).</li>
</ul>
<p>Routes use only open walkways and follow the direction of escalators. Nothing is stored: after a new QR scan or a closure, ask again.</p>
<pre><code>POST {{ $base }}/malls/kuet-city-mall/routes
{"from": "checkpoint:k3j9x2m1q8wa", "to": "unit:1-205", "step_free": true}

200
{"data": {
  "map_id": "1ea35cd9-...", "mall_ref": "kuet-city-mall", "cost": "time", "step_free": true,
  "from": {"place": "checkpoint:k3j9x2m1q8wa", "label": "Main entrance", "node_code": "G-C01"},
  "to": [{"place": "unit:1-205", "label": "Shop 1-205", "node_code": "E-1-205"}],
  "total": {"length_m": 37.0, "seconds": 61.7, "minutes": 2},
  "floors": ["G", "1"],
  "path": [{"node_code": "G-C01", "floor_code": "G", "node_type": "checkpoint", "position": {"x": 0, "y": 0, "z": 0}}, ...],
  "legs": [{"to": "unit:1-205", "label": "Shop 1-205", "length_m": 37.0, "seconds": 61.7, "from_index": 0, "to_index": 6}],
  "steps": [
    {"type": "start", "instruction": "Start at Main entrance.", "floor_code": "G", ...},
    {"type": "walk", "instruction": "Walk 10 m.", "length_m": 10.0, "seconds": 8.3, ...},
    {"type": "connector", "instruction": "Take Central Lift up to First floor.", "to_floor_code": "1", ...},
    {"type": "walk", "instruction": "Turn right and walk 20 m.", ...},
    {"type": "arrive", "instruction": "Arrive at Shop 1-205.", ...}
  ]
}}</code></pre>
<p>Step types: <code>start</code>, <code>walk</code> (a new walk step begins at each turn of 30 degrees or more), <code>connector</code> (lift, escalator or stairs), <code>stop</code> (an intermediate destination) and <code>arrive</code>.</p>

<h2 id="distances">Distances</h2>
<p>How far several places are from one start, for example to sort shops by how near they are to a visitor who scanned a QR code. Each figure is exactly the <code>total</code> a <a href="#routes">route</a> to that one place would give, with the same rules: open walkways only, escalator directions, <code>step_free</code>, <code>cost</code> and the nearest door of a shop. Parameters (query string or JSON body):</p>
<ul>
    <li><code>from</code> (required): a place. An unknown or hidden start answers 422 like a route.</li>
    <li><code>to</code> (required): a list of 1 to 50 places, each answered on its own.</li>
    <li><code>step_free</code>, <code>cost</code>: as for routes.</li>
    <li><code>hidden_floors</code>: floor codes the visitor cannot see; places there answer <code>floor_hidden</code> and no route passes through them, as in the embedded map.</li>
</ul>
<p>Each result has a <code>status</code>: <code>ok</code> (with <code>length_m</code>, <code>seconds</code>, <code>minutes</code>, the door reached as <code>node_code</code> and its <code>floor_code</code>), <code>unreachable</code> (no open route, for example step-free with the lift closed), <code>closed</code> (closed or hidden now), <code>floor_hidden</code> or <code>unknown_place</code>. Results come in the order asked. Nothing is stored.</p>
<pre><code>POST {{ $base }}/malls/kuet-city-mall/distances
{"from": "checkpoint:k3j9x2m1q8wa", "to": ["unit:1-205", "shop:shop-gadget-hub", "unit:G-999"], "step_free": true}

200
{"data": {
  "map_id": "1ea35cd9-...", "mall_ref": "kuet-city-mall", "cost": "time", "step_free": true,
  "from": {"place": "checkpoint:k3j9x2m1q8wa", "label": "Main entrance", "floor_code": "G"},
  "results": [
    {"place": "unit:1-205", "label": "Shop 1-205", "status": "ok", "message": null, "length_m": 37.0, "seconds": 61.7, "minutes": 2, "node_code": "E-1-205", "floor_code": "1"},
    {"place": "shop:shop-gadget-hub", "label": null, "status": "closed", "message": "Gadget Hub is closed or hidden now.", "length_m": null, ...},
    {"place": "unit:G-999", "label": null, "status": "unknown_place", "message": "...", "length_m": null, ...}
  ],
  "computed_at": "2026-12-15T10:00:00+06:00"
}}</code></pre>

<h2 id="checkpoints">QR checkpoints</h2>
<p>Each QR code printed in the mall holds only an address of the Smart Mall app with a random slug, for example <code>http://127.0.0.1:8000/malls/kuet-city-mall/map/qr/k3j9x2m1q8wa</code>. The slug stays the same when a new map version is published. Your app resolves it:</p>
<pre><code>GET {{ $base }}/checkpoints/k3j9x2m1q8wa

200 {"data": {"slug": "k3j9x2m1q8wa", "checkpoint_code": "G-C01", "label": "Main entrance", "mall_ref": "kuet-city-mall",
      "map_id": "...", "floor_code": "G", "node": {...}, "qr": {"x_m": -0.8, "y_m": 0, "z_m": 1.4, "yaw_deg": 0, ...},
      "start": "checkpoint:k3j9x2m1q8wa"}}</code></pre>
<p>Refusals carry a <code>reason</code>: <code>unknown</code> (404), <code>retired</code> (410: the code was taken down), <code>not_on_map</code> (409: the current map does not have it) and <code>no_map</code> (404). Use <code>start</code> as the <code>from</code> of a route or an embed link.</p>

<h2 id="embed">Embedded map</h2>
<p>The embedded map is a page of this service shown in an iframe of your site: floor plans, walkways, shops and facilities, the route with its steps, floor tabs, zoom and pan, English or Bangla labels. It works on phones and needs no key in the browser.</p>
<h3>1. Your server asks for a link</h3>
<pre><code>POST {{ $base }}/embed-links
Authorization: Bearer ism_...
{"mall_ref": "kuet-city-mall", "from": "checkpoint:k3j9x2m1q8wa", "to": "unit:1-205", "step_free": false, "lang": "bn"}

201 {"data": {"url": "{{ url('/embed/maps') }}/1ea35cd9-...?expires=...&amp;signature=...", "expires_at": "...", "map_id": "...", "mall_ref": "kuet-city-mall"}}</code></pre>
<ul>
    <li><code>mall_ref</code> or <code>map_id</code> (one is required); <code>from</code> and <code>to</code> (optional places, <code>to</code> may be a list); <code>step_free</code>; <code>cost</code>; <code>lang</code> <code>en</code> or <code>bn</code>; <code>minutes</code> 1 to 60 (default {{ $linkMinutes }}).</li>
    <li>The link must be opened within its minutes; the opened page then works for {{ $sessionMinutes }} minutes. Create a new link for each page view.</li>
    <li>The key needs at least one allowed origin; otherwise the answer is 422 with reason <code>no_origins</code>.</li>
</ul>
<h3>2. Your page shows it</h3>
<pre><code>&lt;iframe src="(the url)" title="Mall map" style="width:100%;height:600px;border:0" allow="fullscreen; xr-spatial-tracking"&gt;&lt;/iframe&gt;</code></pre>
<p>Only the key's allowed origins may frame the page (<code>Content-Security-Policy: frame-ancestors</code>). Revoking the key or unpublishing the map ends every open embed: its next request answers "This map has expired. Reload the page." A tampered or expired link answers 403.</p>

<h2 id="messages">Embed messages</h2>
<p>The embedded map tells your page what happens with <code>postMessage</code> (sent only to the key's allowed origins). Every message has <code>source: "ism-map"</code> and <code>mapId</code>.</p>
<x-scroll-table label="Embed messages">
    <thead><tr><th>Type</th><th>Sent when</th><th>Fields</th></tr></thead>
    <tbody>
        <tr><td><code>ism-map:ready</code></td><td>The map has loaded</td><td><code>floors</code>, <code>name</code></td></tr>
        <tr><td><code>ism-map:route</code></td><td>A route is shown (also when it changes after a closure; the map asks again every minute)</td><td><code>total</code>, <code>floors</code>, <code>from</code>, <code>to</code>, <code>step_free</code></td></tr>
        <tr><td><code>ism-map:floor</code></td><td>Another floor is shown</td><td><code>floor</code></td></tr>
        <tr><td><code>ism-map:error</code></td><td>A route or the map could not be loaded</td><td><code>reason</code> (<code>unknown_place</code>, <code>unreachable</code>, <code>closed</code>, <code>session</code>, ...), <code>message</code></td></tr>
    </tbody>
</x-scroll-table>
<p>Your page can steer the map (messages from other origins are ignored):</p>
<pre><code>const frame = document.querySelector('iframe').contentWindow;
frame.postMessage({type: 'ism-map:navigate', from: 'checkpoint:k3j9x2m1q8wa', to: 'facility-type:toilet', stepFree: true}, '{{ url('/') }}');
frame.postMessage({type: 'ism-map:floor', floor: '1'}, '{{ url('/') }}');

window.addEventListener('message', (event) => {
  if (event.origin !== '{{ url('/') }}' || event.data?.source !== 'ism-map') return;
  if (event.data.type === 'ism-map:route') console.log(event.data.total.minutes + ' min');
});</code></pre>

<h2 id="ar">AR directions</h2>
<p>On phones that can show AR (Chrome on Android with Google Play Services for AR), the embedded map shows <b>View in AR</b> once a route is shown. It opens this service's AR page in a new tab; your page needs nothing more than <code>xr-spatial-tracking</code> in the iframe's <code>allow</code> list, so the map can ask the browser whether AR works (without it, the button shows on every Android phone and the AR page checks). iPhones and computers keep the 2D map.</p>
<ul>
    <li>The visitor lines the view up with any QR code of the mall: the camera reads the code from about half a metre to a metre (Chrome's camera access and barcode reader) and the route starts at that code. The page then offers <b>Connect to Wall</b>: the back of the phone is held flat and still on the wall at the code, then taken away. The touch measures which way the wall faces more exactly than a small code seen nearly straight on. It is told from the camera turning dark or tracking pausing together with the phone's tilt, stillness and heading, never from a dark picture alone, and it is used only when tracking comes back unchanged. <b>Continue without calibration</b> keeps the QR code's own line-up; <b>Recalibrate</b> repeats it later.</li>
    <li>Arrows on the floor, a pin at the destination, the next step with its distance, and the distance and time left. After a lift, escalator or stairs the visitor lines up again at a code of the new floor. More than 4 m off the route for a few seconds offers a new route from where the visitor stands.</li>
    <li>QR codes must be printed at their real size (18 cm unless the map package says otherwise): the phone measures its distance to a code by the code's size. Administrators print them from the map's <b>QR codes</b> page with <b>Print signs at real size</b>.</li>
    <li>WebXR needs a secure page: the service must be reached over https (or as <code>localhost</code> / <code>127.0.0.1</code>, for example through <code>adb reverse</code> while testing).</li>
</ul>
<p>The AR page cannot be framed (<code>frame-ancestors 'none'</code>); its link is signed, valid {{ $linkMinutes }} minutes, and asked for by the open embedded map with its own session, so your server does nothing extra.</p>

<h2 id="closures">Closures</h2>
<p>A walkway, lift or escalator can be closed for a while; routes avoid it at once. Administrators use the Closures page of a map; another system can use the API with <code>graph:write</code>:</p>
<pre><code>PATCH {{ $base }}/maps/{id}/edges
{"from": "G-X-Central-Lift", "to": "1-X-Central-Lift", "status": "closed", "reason": "Lift maintenance", "both_ways": true}</code></pre>
<p><code>status</code> is <code>closed</code> or <code>open</code>; <code>both_ways</code> defaults to true. Node codes come from the map package. 422 when the two nodes are not joined by a walkway.</p>

<h2 id="shops">Shops (shops:sync)</h2>
<p>The Smart Mall app owns each shop: its stable id within its mall, its name, its codes and its opening schedule. The map service owns where the entrances are, their walkways and which entrance belongs to which shop. A key with <code>shops:sync</code> serves one mall, named by the app's stable mall id on the API keys page; it sends only that mall's shops and only on the maps given to it. One mall edits a map's shop list: the first to change it, or the one an administrator chose under <b>Edit</b> (Shop editor mall ID) on the Maps page. Every other key given the map only views the shops; the editor attaches its own shops and assigns, clears and detaches any shop of the list. It cannot move entrances, change walkways or touch signs, and <code>maps:read</code>, <code>annotations:write</code> and <code>graph:write</code> do not include it. Names and codes are never used to match a shop to a door.</p>
<pre><code>PUT {{ $base }}/shops/5f1c2a77-…                   register: attach to every map the mall edits (safe to repeat)
→ {"data": {…}, "details": "created", "maps": ["60c6efd9-…"], "attached": ["60c6efd9-…"], "skipped": []}

PUT {{ $base }}/maps/{map}/shops/5f1c2a77-…        attach to this map (safe to repeat)
{"name": "Tech Galaxy", "codes": ["G-07"], "timezone": "Asia/Dhaka", "version": 12,
 "schedule": {"type": "daily", "intervals": [{"opens": "10:00", "closes": "14:00"}, {"opens": "16:00", "closes": "22:00"}]}}

PATCH {{ $base }}/shops/5f1c2a77-…                 same body: new details for every map of the key where it is attached
PUT {{ $base }}/maps/{map}/entrances/E-G-101/shop    {"shop_id": "5f1c2a77-…"}
DELETE {{ $base }}/maps/{map}/entrances/E-G-101/shop  clear; the entrance and its walkways stay
DELETE {{ $base }}/maps/{map}/shops/5f1c2a77-…      detach; 409 with "entrances" while any are assigned</code></pre>
<ul>
    <li><b>Register.</b> <code>PUT /shops/{shopId}</code> saves the details and attaches the shop to every map of the key whose shop list its mall edits. Being granted a map is not enough: a map nobody edits yet, or one another mall edits, receives nothing, and <code>maps</code> is empty until an administrator sets the mall as the map's editor (send it again then). A shop detached from a map on purpose is not attached there again (<code>"skipped": [{"map_id": …, "reason": "detached"}]</code>) until it is attached to that map explicitly; a new version of the map keeps it off too. A <code>stale</code> registration attaches it nowhere.</li>
    <li><b>Version.</b> Send a number that grows with every change of the shop. A repeat of the same version answers <code>"details": "unchanged"</code>; an older version that arrives late answers <code>"stale"</code> and changes nothing. Updating never attaches the shop to another map.</li>
    <li><b>Schedule.</b> Always the full schedule, in the same format as door and sign hours: <code>{"type": "always"}</code>, <code>once</code> (<code>start</code>, <code>end</code> as <code>2026-12-10T09:00</code>), <code>daily</code> (<code>opens</code>, <code>closes</code>), <code>weekly</code> (<code>days</code> 0 Sunday … 6 Saturday, <code>opens</code>, <code>closes</code>) or <code>per_day</code> (<code>hours</code> by day). A day may give up to four <code>intervals</code> instead of one opens and closes; they must not overlap. A closing time before the opening time runs past midnight into the next day, must be the day's last interval and must end before the next day's first one. <code>null</code> means the shop has no opening hours: it is closed. Times are wall-clock times in <code>timezone</code>. A weekly day off is a day without hours; a closure on one date is sent as <code>null</code> while the mall has the shop suspended.</li>
    <li><b>Doors.</b> A shop may have several entrances and several main doors. <code>shop:&lt;id&gt;</code> and <code>unit:&lt;code&gt;</code> stand for all of them; a route goes to whichever is nearest from the start.</li>
    <li><b>Open or closed</b> is worked out when a map is read, so no call is needed when a shop opens or closes. A door assigned to a shop takes the shop's hours; whether visitors see it closed or not at all outside them stays the map's own setting.</li>
    <li><b>Errors.</b> 403 with <code>reason</code> <code>missing_ability</code> for a key without <code>shops:sync</code> (one made only to view), <code>no_mall</code> for a key that serves no mall, or <code>not_editor</code> when another mall edits the map's shops; 404 for a map not given to the key, or a <code>PATCH</code> for a shop attached to none of its maps; 409 <code>still_assigned</code>; 422 <code>not_attached</code> (the shop is not attached to that map) or <code>not_an_entrance</code>.</li>
</ul>

<h2 id="facilities">Facilities (facilities:sync)</h2>
<p>The Smart Mall app owns each facility: its stable id within its mall, its name, type (<code>toilet</code>, <code>prayer_room</code>, <code>information</code>, <code>exit</code>, <code>atm</code>, <code>lift</code> or <code>other</code>), floor code, whether it is step-free, status (<code>open</code>, <code>temporarily_closed</code> or <code>archived</code>) and location note. Registering lists it on every map of the key whose directory its mall edits (the same editor mall as for shops); a facility detached on purpose stays off that map until it is attached there explicitly. Only an administrator in the 3D editor places it on a node of its floor: no key can. The key needs a mall id, and <code>facilities:sync</code> is never implied by another ability.</p>
<pre><code>PUT {{ $base }}/facilities/f-0001
{"name": "Toilets", "facility_type": "toilet", "floor_code": "G", "is_accessible": true,
 "status": "open", "location_note": "Behind the food court", "version": 3}
→ {"data": {"facility_id": "f-0001", "placement": "not_placed", …}, "details": "created", "maps": ["60c6efd9-…"], "attached": ["60c6efd9-…"], "skipped": []}</code></pre>
<ul>
    <li><b>Placed</b> means linked to a node on the facility's floor. Only then is it a destination: <code>facility-id:&lt;id&gt;</code>, and <code>facility:</code> and <code>facility-type:</code> while it is open. Two facilities with the same name stay apart by their ids.</li>
    <li><b>Moved.</b> When the Smart Mall app moves a placed facility to another floor, it is <code>moved</code> until an administrator places it again; visitors are never sent to the old floor.</li>
    <li><b>Temporarily closed</b> stays listed as closed and is not chosen by <code>facility-type:</code>. <b>Archived</b> is no destination but keeps its node, so restoring it needs no new placement.</li>
    <li><b>Unlinking</b> in the editor removes only the link: the node, its walkways and facilities imported with the map stay.</li>
</ul>

<h2 id="displays">Ads and signs (displays:sync)</h2>
<p>The Smart Mall app owns the content of each ad or sign: its stable id within its mall, its kind (<code>advertisement</code> or <code>shop_sign</code>), text (up to 60 characters), second line (up to 80), picture (a PNG, JPEG or WebP data URL under 1 MB, or <code>null</code>), <code>schedule</code> (the format of the annotations above, or <code>null</code> for always) and <code>hidden</code>. Registering lists it on every map of the key whose directory its mall edits; one detached on purpose stays off that map until it is attached there explicitly. Only an administrator in the 3D editor places it, on a wall or the floor: no key can. The key needs a mall id, and <code>displays:sync</code> is never implied by another ability.</p>
<pre><code>PUT {{ $base }}/displays/3f0b7c1e-2a4d-4f7a-9d61-0c5e8a1b2c3d
{"kind": "advertisement", "text": "Winter sale", "subtitle": "Level 1, all week", "picture": null,
 "schedule": {"type": "daily", "opens": "10:00", "closes": "21:00"}, "hidden": false, "version": 1}
→ {"data": {"display_id": "3f0b…", "placement": "not_placed", …}, "details": "created", "maps": ["60c6efd9-…"], "attached": ["60c6efd9-…"], "skipped": []}</code></pre>
<ul>
    <li><b>Not placed</b> means no visitor sees it: it has no annotation. The editor lists it under <b>Mall ads and signs</b>.</li>
    <li><b>Placed</b>, it is an annotation with its <code>display_id</code>. Its content always comes from the Smart Mall app: an editor save never changes it, and a new version from the app changes what visitors see without moving it. Size, facing, height, colours and unit code stay with the editor.</li>
    <li><b>Pictures.</b> Every update sends the whole picture; the same bytes keep the stored file, a new one replaces it and gets a new signed link, and <code>null</code> removes it.</li>
    <li><b>Hidden</b> or outside its schedule, visitors do not see it; it keeps its place.</li>
    <li><b>Removed</b> (<code>DELETE /displays/{displayId}</code>): it leaves every map with its placements and picture, and registering it again answers 409 <code>removed</code>.</li>
</ul>

<h2 id="errors">Errors and limits</h2>
<x-scroll-table label="HTTP statuses">
    <thead><tr><th>Status</th><th>Means</th></tr></thead>
    <tbody>
        <tr><td>401</td><td>No key, or a key that is unknown, revoked or expired</td></tr>
        <tr><td>403</td><td>The key lacks the ability (<code>reason: missing_ability</code>; or, for <code>shops:sync</code>, it serves no mall or its mall does not edit the map's shops); or a tampered or expired embed link</td></tr>
        <tr><td>404</td><td>Unknown or unpublished map, a map not given to the key, a mall without a published map (or whose map is not given to the key), an unknown QR code</td></tr>
        <tr><td>409, 410</td><td>A QR code not on the current map, or retired; detaching a shop, facility or ad or sign still assigned, linked or placed on the map (<code>still_assigned</code>, <code>still_linked</code>, <code>still_placed</code>); registering an ad or sign that was removed (<code>removed</code>)</td></tr>
        <tr><td>422</td><td>Validation failed (<code>errors</code> per field), with <code>reason</code> <code>unknown_place</code>, <code>unreachable</code>, <code>closed</code> (the destination is hidden, or closed now and hidden when closed) or <code>no_origins</code> where it applies</td></tr>
        <tr><td>429</td><td>Too many requests: {{ $perMinute }} per minute per key</td></tr>
    </tbody>
</x-scroll-table>

<h2 id="frame">Coordinates</h2>
<p>All positions are in the map's frame <code>ism-mall-local-v1</code>: metres, x and y horizontal, z up, headings in degrees counterclockwise from +x. Floor models (glTF) are Y-up: <code>(x, z, -y)</code>. Plan images have pixel (0,0) at the top-left corner at <code>(world_origin_x_m, world_origin_y_m)</code>, <code>metres_per_pixel</code> per pixel, no rotation.</p>
</div>
@endsection
