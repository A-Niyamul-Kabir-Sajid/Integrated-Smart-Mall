# Mobile WebXR route pipeline

This document is the implementation handoff for delivering a live camera AR route like the referenced video. It describes the current prototype path and what deployment must connect. Production hostnames and origins are deployment configuration.

## Ownership and entry point

**Visitor rollout order (2026-12-05).** First deliver live route arrows on Android. When tracking is ready, try visual positioning if a built camera map is available and watch for checkpoint QR codes immediately. A valid active QR for the current published map takes priority. If the visitor is still unlocated after 10 seconds, ask them to point at a mall QR sign. If visual positioning is unavailable, show the QR instruction immediately. Preserve the destination and align at the detected checkpoint before drawing arrows. A physically visible shop or facility label, advertisement, or other AR content belongs to a later phase. Selecting a shop or facility as a route destination is part of the first phase.

- The main Smart Mall app owns the visitor-facing map page and destination context. `App\\Modules\\MapsNavigation` calls the map service through its API gateway.
- The map service owns published floor maps, 2D/3D floor assets, the navigation graph, QR checkpoint poses, route calculation, the embedded visitor map and the AR page.
- A visitor starts from the map page, chooses a destination, then opens **View in AR**. The AR page opens as a top-level map-service page because immersive WebXR AR cannot run inside a cross-origin iframe.
- The target is Android Chrome with WebXR `immersive-ar` on an ARCore-capable device. Other devices continue with the 2D map and written directions.

## Request to live camera pipeline

1. **Deploy both apps over HTTPS.** Configure the main app's `MAP_SERVICE_URL` and `MAP_SERVICE_KEY`, the service's allowed embed origins, public asset URLs and QR base URL. Keep API keys server-side. The browser receives public map data and temporary signed asset links. Confirm camera access, CORS, iframe `xr-spatial-tracking` policy for capability detection, and top-level AR navigation on the deployed domains.
2. **Prepare and publish a map.** Process the floor scan in Blender, export a validated map package, import it to the map service, then publish it. Include a walkable navigation graph, shop entrances and destinations, connector stops across floors, and active QR checkpoints. Each checkpoint needs a known position, face direction, floor and printed physical size. Install and verify signs at their mapped positions.
3. **Visitor opens the map.** The main app resolves the mall and destination, obtains the service embed link using its server API key, and displays the service's embedded map. The visitor can inspect the floor in 2D or 3D and select a destination.
4. **Service computes the route.** The map service resolves the origin checkpoint and destination against its published graph, applies walkway closure and accessibility constraints, and returns route geometry and steps. The AR page receives map/floor metadata, checkpoint poses, route points, destination and connector information through the signed embed/AR-link flow.
5. **Detect support and request camera permission.** Test secure context, Android/Chrome eligibility, WebXR support and `navigator.xr.isSessionSupported('immersive-ar')`. If supported, explain camera use and request the immersive AR session from a direct user tap. If a prerequisite fails or permission is denied, return the visitor to the 2D map with written steps.
6. **Draw the route in the camera view.** The visitor's 3D map viewer loads the published floor GLB. The live AR page uses the map coordinates and checkpoint alignment to draw floor arrows, turns and the destination pin over the camera view. Starting QR guidance requires neither a GLB download in the AR page nor a recorded walkthrough.
7. **Establish the real-world anchor.** Ask the visitor to point at or hold the phone to a printed QR. Decode its public checkpoint slug, retrieve the mapped pose and fit its four visible corners using the known printed size. Estimate rotation and translation from the phone camera to the map frame, average stable sightings (at least two, agreeing within 10°), then place route geometry relative to that transform. Do not expose private map coordinates in the QR URL. Then offer **Connect to Wall** (ISM-203). The back of the phone is held flat on the code's wall while the camera is covered, and the touch gives the wall's facing more exactly than the code's small square. Contact needs a covered camera (a dark picture after a bright one, paused tracking, or the camera at a hit-test wall plane) **and** an upright, still phone facing the code's wall near the code. The heading under the cover comes from the gyroscope, linked to the tracked heading just before. The result is used only after tracking returns with that link unchanged and the camera in front of the wall. On an `XRReferenceSpace` `reset` the alignment is dropped and the visitor scans a QR code again.
8. **Track and guide.** Update the camera pose each frame and render the overlay aligned to the floor. Show the current step and distance. Detect departure from the route and offer a recalculated route from the nearest graph node. At a lift or floor change, show the connector instruction, then prompt for a QR alignment on the destination floor and reset the anchor. Announce arrival near the destination.
9. **Recover and close.** If tracking is lost, the session ends, the floor asset fails or the checkpoint cannot be recognized, explain the issue and offer realignment or the 2D route. Stop the XR session and camera tracks when the visitor exits. Make no accuracy claims until on-site alignment and drift checks pass.

## Deployment and acceptance checks

- Both deployed apps use HTTPS, allowed origins and signed asset links work, QR codes open the intended mall/checkpoint, and revoking the server API key blocks future map access.
- On a supported Android Chrome phone, destination selection opens a top-level AR page, requests permission on user action, shows the live camera and anchors route arrows after alignment.
- Verify turns, distance steps, arrival, off-route recovery, tracking loss, lift/floor changes and QR re-alignment on every mapped floor.
- Confirm unsupported browsers and denied permissions retain a working 2D route. iPhone/Safari and desktop must not show a misleading AR launch action.
- Measure alignment and drift at real QR signs and record results in manual check 46 before publishing accuracy claims.

## Current implementation and handoff

The service already has the embedded map, 3D floor display, AR directions page, QR pose alignment, route overlay, multi-floor prompt and computer preview. Entry points include `map-service/resources/views/embed/ar.blade.php`, `map-service/public/ar/ar.js`, `map-service/public/ar/code-scanner.js`, `map-service/public/ar/ar-math.js`, `map-service/public/ar/wall-calibration.js` (Connect to Wall) and `map-service/routes/web.php`. The manual end-to-end guide is `guide/TestByYourself/46_ar_directions.md`.

The next agent should compare the deployed runtime against this checklist and the existing AR code. Production-domain wiring, real-device WebXR validation and site alignment measurement are the next integration and acceptance work. Do not rebuild existing features without finding a specific gap. Ads and exposure-time tracking are production scope under D-024 and are outside this navigation pipeline.
