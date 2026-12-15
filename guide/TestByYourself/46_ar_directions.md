# 46 AR directions on an Android phone

**Covers:** EPIC-05 Maps & Navigation, Jira ISM-65 (story ISM-63) and ISM-203 (Connect to Wall), the separate app `map-service/` (decision D-023) and the Smart Mall app's Map page (`app/Modules/MapsNavigation`)
**Automated tests:** `map-service/tests/Feature/ArDirectionsTest.php`, `map-service/tests/Feature/HiddenFloorAndViewerLaunchTest.php`, `map-service/tests/js/ar.test.mjs`, `map-service/tests/js/wall-calibration.test.mjs`, `map-service/tests/js/ar-camera.test.mjs`, `tests/Feature/Modules/MapsNavigation/MallMapPageTest.php`
**Needs:** nothing else; this file is self-contained. Part B also needs an Android phone that supports ARCore, its USB cable, a printer, tape, a tape measure of at least 5 m and a large set square (or a sheet of A4 paper for a right angle).
**Time:** part A about 20 minutes on a computer; part B about 60 minutes with the phone.

## What you are proving

A visitor on an Android phone taps **AR navigation**. The rear camera opens straight away: no `Start AR` screen, and no QR code is needed first. Over the camera the page draws the walking lane on the floor with chevrons and a moving glow, a pin that stays at the destination, turn cues (`← Turn left`, `Turn right →`, `↶ Turn around`), a red edge with `⚠ Off route — move left/right` when the visitor leaves the lane, a small map in the corner whose cone turns with the phone, **🧭 Align**, a voice on/off button (`🔇`/`🔊`), and boards for the visible ads (`AD`) and shop signs (`SHOP`) on the current floor. On ARCore phones in Chrome, **⚡ Live 6-DoF AR** switches to WebXR tracking (`local-floor`, `hit-test`, `dom-overlay`), so walking moves the view without pressing **Next ›**. While the camera is on, any QR code of the mall it sees is read and lines the view up again, in both modes, so walking past a printed code corrects the position and direction without pressing anything. In live 6-DoF mode the compass and the tracking work together (ISM-204): the phone remembers how its compass sits against the map each time a QR code lines it up, so the next live start lines up roughly by the compass before any code is seen; a code's real distance is measured from the wall it hangs on (hit test) or from the phone's own movement, so a code printed at another size still lines up in the right place and the page says what size it looks; and the compass warns when the tracked direction drifts away from it. After a QR code lines the view up, the page says **QR code verified** with the floor and the code's place and offers **Connect to Wall** (ISM-203): the visitor holds the back of the phone flat and still on the wall at the code and then takes it away, which measures which way the wall faces more exactly than a small code seen nearly straight on. The touch is told from the camera turning dark or the tracking pausing **together with** the phone being upright, still, facing the code's wall and near the code, never from a dark picture alone; the result is used only when tracking comes back unchanged, otherwise the page says why and offers **Try again** or **Continue without calibration**. The page never claims an exact or zero error: part B measures it. Hidden ads and signs, and anything on a hidden floor, never appear. Computers and iPhones never show the AR button, and tampered, expired or revoked AR links are refused. Part B also records how well the AR view lines up, which conflict C-07 still needs.

## Setup

1. PHP 8.3 or newer, Composer, Node, `curl.exe`, Chrome or Edge, and Blender 4.2 or newer at `C:\Program Files\Blender Foundation\Blender 5.3\blender.exe` (if missing: `winget install --id BlenderFoundation.Blender`).
2. In PowerShell, in the project folder, build the two-floor test mall with QR codes, shops, a lift and an escalator (the Blender pipeline's own test, about 15 seconds):

```powershell
$blender = "C:\Program Files\Blender Foundation\Blender 5.3\blender.exe"
Remove-Item -Recurse -Force tools/blender/work/manual46 -ErrorAction SilentlyContinue
& $blender -b --factory-startup --python-exit-code 1 -P tests/Blender/test_ism_map.py -- --keep tools/blender/work/manual46
```

**Expect:** `66 passed, 0 failed`.

3. Map service, in the project folder (`migrate:fresh` **deletes the map service's own data**):

```powershell
cd map-service
composer install
if (-not (Test-Path .env)) { copy .env.example .env; php artisan key:generate }
php artisan migrate:fresh --seed --force
php artisan map:import ../tools/blender/work/manual46/package --name="Test mall" --mall=niagara-city-mall --publish
php artisan api-key:create "Smart Mall app" --ability=maps:read --origin=http://127.0.0.1:8000
cd ..
```

**Expect:** `Imported “Test mall” ... (published)` and `Embedded map allowed on: http://127.0.0.1:8000`, then a key starting `ism_`.

4. Smart Mall app, in the project folder (`migrate:fresh` **deletes local data**): in `.env` set `MAP_SERVICE_URL=http://127.0.0.1:8100` and `MAP_SERVICE_KEY=<the ism_ key>`, then:

```powershell
php artisan config:clear
php artisan migrate:fresh --seed
npm run build
```

5. Start both, each in its own PowerShell window, and keep them open:
   - in `map-service`: `php artisan serve --host=127.0.0.1 --port=8100`
   - in the project folder: `php artisan serve` (<http://127.0.0.1:8000>)

6. Check the connection: `php artisan maps:service-check`. **Expect:** "Connected. Published maps:" and "Test mall".

Accounts: none for visitors. Map service administrator: `admin@map.test`, password `password`, at <http://127.0.0.1:8100/login>.

### Only for part B: the phone

7. On the phone:
   - It must support ARCore (Google's list: <https://developers.google.com/ar/devices>).
   - Install or update **Google Play Services for AR** from the Play Store, and update **Chrome**.
   - In **Settings → About phone**, tap **Build number** seven times, then turn on **Developer options → USB debugging**.
8. On the computer, install the Android platform tools (`winget install --id Google.PlatformTools`, then open a new PowerShell). Connect the phone by USB and allow debugging on the phone, then:

```powershell
adb devices
adb reverse tcp:8000 tcp:8000
adb reverse tcp:8100 tcp:8100
```

**Expect:** the phone listed as `device`; each `reverse` line prints its port or nothing. On the phone, `http://127.0.0.1:8000` now opens the Smart Mall app running on the computer, and `127.0.0.1` counts as a secure address, which AR needs. Run the two `reverse` lines again whenever the cable is reconnected.

### Create the data this file needs

1. Sign in at <http://127.0.0.1:8100/login> as `admin@map.test` open <http://127.0.0.1:8100/admin/maps> and click **QR codes** on the test map. Note the addresses of these two QR codes. Each looks like `http://127.0.0.1:8000/malls/niagara-city-mall/map/qr/<12 letters and digits>`:
   - **G-C02**: "Side corridor, west wall by the lift", floor G, 4 m from the lift.
   - **1-C02**: "Pillar P2 north row, south face", floor 1, 11 m from shop 1-105.
2. For part B only:
   - Click **Print signs at real size** and print at 100 % ("Actual size", not "Fit to page").
   - **Expect:** one code per page. Under each are its code, its label and "the black square is 18 cm wide. Hang it upright on floor … with its centre 1.40 m above the floor". Measure the black square with a ruler: 18 cm (± 2 mm).
   - Tape the **G-C02** sign upright on a wall with about 5 m of free floor in front of it and to the sides, its centre 1.40 m above the floor.
   - Tape the **1-C02** sign on another wall with about 11 m of free floor in front of it (a corridor is best).

The test mall is not your building, so its walls will not match your room. The arrows are drawn from the code you line up at, so judge them by their direction from the code and by the distances, not by your walls.

## Part A: on a computer

### A1. No AR button on a computer

1. Open <http://127.0.0.1:8000/malls/niagara-city-mall/map> in Chrome on the computer.
2. In the frame choose From "Side corridor, west wall by the lift (G)" (not the one ending "(1)"), To "Shop 1-105", click **Show route**.

**Expect:** "1 min · 32 m · Ground floor → First floor" and the steps "Walk 4 m. · Take Central Lift up to First floor. · …". There is **no** "View in AR" button: a computer cannot show AR.

### A2. The AR page and its preview

1. In PowerShell, in `map-service`: `php artisan tinker ..\guide\TestByYourself\scripts\ar-preview-link.php`.

**Expect:** `AR page (open within 15 minutes): http://127.0.0.1:8100/embed/maps/<id>/ar?expires=…&signature=…#preview`.

2. Open that address in Chrome on the computer.

**Expect:**
- No `Start AR` gate or floor-scanning instructions: the 3D AR HUD opens immediately with **AR Navigation**, **To Shop 1-105**, total distance/time, a `From` selector, and an upper floating signboard card.
- Center/lower view renders a glowing 3D perspective floor route with animated chevrons (`>>>`), a floating 3D turn/destination beacon pin, and floating spatial **AD** (gold) and **SHOP** (emerald) billboards for visible advertisements and shop signs placed on the active floor (with 3D floor anchor stems or left/right distance indicators).
- Bottom-left shows a live 2D mini-map radar plotting walkways, the active blue route, gold ad dots, emerald shop sign dots, destination pin, and user heading cone.
- In `#preview` mode, a toast notes preview mode with camera disabled; `Next ›`, `‹ Prev`, **Steps**, and arrow keys step through all instructions and advance the 3D path, billboards, and mini-map cleanly. Tapping the top-right speaker button (`🔇` / `🔊`) turns spoken turn-by-turn voice guidance on/off.

3. Tap **Next ›** and **Steps**.

**Expect:**
- The floating arrow and instruction card advance through each route step (`Walk 4 m.`, `Take Central Lift up to First floor.`, etc.) until `Arrive at Shop 1-105.`.
- Tapping **Steps** opens the floating steps drawer and tapping any step jumps straight to it.

4. Open the same link without `#preview` on a desktop browser with camera denied.

**Expect:**
- A compact red camera prompt appears with **Enable camera**, while the floating route instructions remain visible and interactive underneath.

### A3. Inside an app's built-in browser

Apps such as Instagram, Facebook and Messenger open links in their own built-in browser, which often refuses the camera. This part pretends to be one by changing the browser's user agent.

1. In PowerShell, in `map-service`: `php artisan tinker ..\guide\TestByYourself\scripts\ar-preview-link.php`. Copy the printed address **without** the `#preview` at its end.
2. In Chrome on the computer open a new tab, press F12, then in DevTools **⋮** → **More tools** → **Network conditions**. Under **User agent** untick **Use browser default**, choose **Custom…** and paste:

```text
Mozilla/5.0 (Linux; Android 14; SM-S918B; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0.0.0 Mobile Safari/537.36 Instagram 361.0.0.35.82 Android
```

3. Keep DevTools open, paste the address from step 1 into the tab and press Enter.

**Expect:**
- Chrome does **not** ask for the camera.
- In red: "This page is open inside Instagram, which often blocks the camera. Open it in Chrome to use AR. The steps below work here too.", with the buttons **Open in Chrome** and **Enable camera**.
- The instruction card and **Next ›** / **Steps** work as in A2.
- Hold the mouse over **Open in Chrome**: the address in the bottom corner starts `intent://127.0.0.1:8100/embed/maps/` and contains `package=com.android.chrome`. (Clicking it on a computer does nothing; on a phone it opens Chrome, see B5.)

4. Replace the custom user agent with the same text without `Instagram 361.0.0.35.82 Android` at the end:

```text
Mozilla/5.0 (Linux; Android 14; SM-S918B; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0.0.0 Mobile Safari/537.36
```

and reload. **Expect:** "This page is open inside another app, which often blocks the camera. Open it in Chrome to use AR. The steps below work here too."

5. Click **Enable camera**. **Expect:** Chrome asks for the camera now (the visitor may still try).
6. Tick **Use browser default** again and reload. **Expect:** no **Open in Chrome** button; Chrome asks for the camera at once, as in A2.4.

### A4. Bangla

1. In PowerShell, in `map-service`: `$env:LINK_LANG='bn'; php artisan tinker ..\guide\TestByYourself\scripts\ar-preview-link.php; $env:LINK_LANG=''`. Open the printed address.

**Expect:**
- "এআর দিকনির্দেশনা" and "গন্তব্য: Shop 1-105". Shop and place names come from the map and stay as they are.
- In red: "এই ফোনে এখানে এআর দেখানো যাচ্ছে না: …".
- The steps start "মেঝের উপর দিয়ে ফোনটি ধীরে ধীরে নাড়ান…".
- After **ক্যামেরা ছাড়া দেখুন**, route steps are in English (as on the map) and the rest is in Bangla, for example "বাকি 32 মিটার · 1 মিনিট".

### A5. The documentation

1. Open <http://127.0.0.1:8100/docs#ar>.

**Expect:** the section **AR directions**:
- the embedded map's **View in AR**;
- `xr-spatial-tracking` in the iframe's `allow` list;
- lining up by camera, then **Connect to Wall** (back of the phone flat on the wall at the code, never a dark picture alone), with **Continue without calibration** and **Recalibrate**;
- printing at real size with **Print signs at real size**;
- the need for https or `127.0.0.1`.

Under **Embedded map** the iframe example reads `allow="fullscreen; xr-spatial-tracking"`.

### A6. The hidden diagnostics panel

1. In PowerShell, in `map-service`: `php artisan tinker ..\guide\TestByYourself\scripts\ar-preview-link.php`. Open the printed address (it ends in `#preview`) in Chrome on the computer.
2. Press F12, open **Console**, type `localStorage.setItem('ism-ar-debug', '1')` and press Enter, then reload the page.

**Expect:** a dark box in the middle of the screen with lines starting `map position`, `phase guiding · camera mode`, `tracking –`, `QR –`, `tilt pitch –°`, `gyro yaw –°`, `calibration –` and `last result –` (a computer has no sensors, so the values are `–`).

3. In the console type `localStorage.removeItem('ism-ar-debug')` and reload. **Expect:** the box is gone; visitors never see it.

## Part B: on the Android phone

Do this part standing by the printed G-C02 sign, with the phone connected and the `adb reverse` lines run (setup steps 7 and 8).

### B1. The AR button on the phone

1. On the phone, scan the printed **G-C02** sign with the camera app, or type its address (from "Create the data this file needs") into **Chrome**. If the camera app opens another browser, copy the address into Chrome.

**Expect:** the Smart Mall app's QR page "You are at: Side corridor, west wall by the lift" with the map, From already set.

2. In the frame choose To "Shop 1-105" and tap **Show route**.

**Expect:** the route ("1 min · 32 m") and, under **Show route**, the button **View in AR**.

3. Tap **AR navigation**.

**Expect:** a new tab opens directly into the live rear camera view (after granting Chrome's camera prompt, if asked) with no `Start AR` gate — showing the floating destination header (`To Shop 1-105`), `🧭 Align`, `🔇`/`🔊` Voice, and `✕ Exit` buttons, the glowing floor lane with static chevrons lit by a forward-flowing energy pulse wave, the **static emerald destination pin** anchored at the ending point, floating 3D **AD** and **SHOP** billboards over the camera feed, the bottom-left 2D mini-map radar with a live 360° heading cone, and the **⚡ Live 6-DoF AR** button (on ARCore Android Chrome).

### B2. Live 6-DoF Chrome ARCore tracking, off-route guidance & ads/shop signs

1. Tap **⚡ Live 6-DoF AR** (to switch from camera+compass into full Chrome WebXR 6-DoF ARCore SLAM) and tap `🧭` if needed while facing down the corridor.
2. Physically walk forward along the corridor, then turn 90°–180° away or step 2 m sideways off the glowing lane.
3. Observe any visible advertisements and shop signs placed on the current floor (for example in the 3D Map Viewer or under **Map ads & signs**).

**Expect:**
- Walking forward dynamically brings the **static emerald destination pin** closer metre-by-metre and advances remaining distance & route steps automatically (no manual `Next ›` clicking needed), while the floor chevrons remain anchored in place with a smooth forward energy pulse wave.
- Turning away from the corridor shows `← Turn left`, `Turn right →`, or `↶ Turn around — route is behind you` and rotates the mini-map radar cone 360° in sync; stepping off the lane highlights the boundary rail red and shows `⚠ Off route — move left/right`.
- Only visible ads/signs on the current floor appear anchored in 3D space (with accurate left/right direction indicators), and hidden or other-floor annotations stay hidden.

### B3. Leave

1. Tap **✕** in the top-right corner.

**Expect:** the camera stops cleanly and the tab closes (or navigates back to the map).

### Accuracy record (for C-07)

Fill this in from B10 (live tracking) and B11 (camera mode). Write what you measured, even when it is bad: the page makes no accuracy claim, and these numbers are the only evidence.

| Mode | Line-up | Run | Sideways offset after 5 m (cm) | Heading error (degrees) = atan(offset ÷ 500) | Heading corrected by (from the toast) | Notes (lighting, wall, phone) |
|---|---|---|---|---|---|---|
| Live | QR only (Continue without calibration) | 1 | | | – | |
| Live | QR only | 2 | | | – | |
| Live | QR only | 3 | | | – | |
| Live | QR + Connect to Wall | 1 | | | | |
| Live | QR + Connect to Wall | 2 | | | | |
| Live | QR + Connect to Wall | 3 | | | | |
| Camera | QR only | 1 | – | facing − code's yaw: | – | |
| Camera | QR + Connect to Wall | 1 | – | facing − code's yaw: | | |

### B4. Building corridor & doorway verification checklist

Run these six live-building checks after placing a surveyed checkpoint QR (e.g. **G-L22** near room 422), a shop entrance with **Also create a shop sign** checked in the 3D editor, one facility, and one scheduled ad:

| Check | What to do | Expected result |
|---|---|---|
| Opposite-direction alignment pass | Start once facing along the corridor, align at **G-L22**, note where the doorway shop sign lands; exit, turn 180° to face the opposite wall, reopen AR, align at **G-L22** again | The same virtual shop sign lands over the **exact same physical doorway** in both runs |
| Stand still and rotate phone | Rotate 360° in place and return to face the shop | The shop sign stays attached to the doorway and returns to the same spot; turning away shows `← Turn left / Turn right → / ↶ Turn around` |
| Walk from G-L22 around a corner | Follow the floor lane around a turn to the selected shop | Floor chevrons stay anchored in the corridor with a forward luminous pulse; destination stays the selected shop (never resets to `Nearest exit`) |
| Walk past two adjacent shops | Walk past two neighbouring shop doorways | Each sign appears above its own doorway (never bleeding through corner walls or covering the selected destination); record observed offset in metres |
| Cover camera briefly (tracking loss) | Cover the rear camera for ~2 seconds | 3D overlays pause immediately, **Tracking paused** appears while keeping the selected destination, and tapping **Re-align** resumes cleanly |
| Pause an ad / hide a floor / exit & restart | Hide an ad in **Map ads & signs** or hide a floor; tap **✕** or **Done · Back to map** and reopen AR | Hidden ad/floor disappears immediately; exiting releases the camera without freezing Chrome and a second AR session starts cleanly |
| 3D Editor companion shop sign | In the 3D viewer, add a new **Shop entrance**, pick a shop, tick **Also create a shop sign**, save, then move the sign higher | The sign inherits the shop ID & name, previews above the door, and moving the sign higher never moves the route endpoint |

### B5. From another app's built-in browser

1. Send yourself the map address `http://127.0.0.1:8000/malls/niagara-city-mall/map` in Facebook Messenger or an Instagram message, and tap it there (not in Chrome). It opens in the app's own browser.
2. Choose To "Shop 1-105", tap **Show route**, then **AR navigation**.

**Expect:** the AR page does not start the camera on its own and says "This page is open inside Messenger, …" (or Instagram, Facebook, "another app") with **Open in Chrome** and **Enable camera**; the steps work.

3. Tap **Open in Chrome**.

**Expect:** Chrome opens the same AR page (To Shop 1-105) and asks for the camera; after **Allow**, the live camera view of B1.3 appears. If more than 15 minutes passed since step 2, the link has expired: go back to the map in Chrome and tap **AR navigation** again.

### B6. Any QR code the camera sees lines the view up

1. Open AR as in B1 (From the G-C02 sign, To Shop 1-105), but do **not** tap **⚡ Live 6-DoF AR**. Turn away from G-C02, walk to the **1-C02** sign and hold the camera about 1 m from it, straight on.

**Expect:** within about a second, without pressing anything: "Aligned to 1-C02.", the **From** selector shows 1-C02's label, and the instruction card and distance start again from 1-C02 (about 11 m to Shop 1-105). The floor lane and the arrow point along the route from the sign.

2. Keep the camera on 1-C02 for 10 seconds. **Expect:** at most one more "Aligned to 1-C02." (a code is used again only after 6 seconds); the view does not jump.
3. Point the camera at the **G-C02** sign again. **Expect:** "Aligned to G-C02." and the route starts there again.
4. Point the camera at any QR code that is not one of the mall's signs (for example one on a product). **Expect:** "This QR code is not on this map." once; the route and From do not change.
5. Tap **⚡ Live 6-DoF AR**, line up at G-C02 as in B2, follow the lane for a few steps, then walk to 1-C02 and look at it from about 1 m for two seconds.

**Expect:** "Aligned to 1-C02." without tapping **🧭 Align**; the lane re-anchors to the sign (no blank "line up" screen in between) and the route starts from 1-C02.

### B7. The compass and live tracking together

You need the printed G-C02 sign (18 cm) and a second print of it at half size: in the print dialog of **Print signs at real size** set **Scale** to **50 %**, and measure its black square: 9 cm. Keep a fridge magnet or a small speaker at hand.

1. **The phone learns its compass.** In Chrome on the phone, long-press the address bar's lock icon → **Site settings** → **Clear & reset** for `127.0.0.1:8100` (so the phone starts with nothing learned). Open AR as in B1 (From the G-C02 sign, To Shop 1-105), do **not** tap **⚡ Live 6-DoF AR**, and hold the camera about 1 m from G-C02, straight on.

**Expect:** "Aligned to G-C02.". The phone has now learned how its compass sits against this map (nothing is sent anywhere; it is kept in Chrome for this map).

2. **A live start without a QR code.** Tap **✕**, open AR again as in B1 and stand about 2 m from G-C02 with your back to it, facing down the free floor. Tap **⚡ Live 6-DoF AR** and keep the phone upright.

**Expect:** within about 2 seconds, without any QR code in view: "Roughly lined up by the compass. Point at a QR code for an exact line-up." and the floor lane is drawn. Its direction may be off by up to about 30° (indoor compasses are pulled by steel). Turn round and point at G-C02 from about 1 m: "Aligned to G-C02." and the lane moves to the exact direction.

3. **Re-align asks for a code.** Tap **🧭 Align**. **Expect:** "Point your camera at the checkpoint"; the compass does **not** line the view up again on its own.
4. **A code printed at half size.** Tape the 9 cm print over the 18 cm sign, with the same centre. Still in live mode, stand 1.5 m in front of it, hold the phone still with the code near the middle of the screen until "Aligned to G-C02.".

**Expect:** about 3 seconds later: "G-C02 looks about 9 cm wide, but the map says 18 cm. The camera measured the distance instead." (8 to 10 cm is fine). The lane starts at the paper, not 1.5 m behind the wall. If the wall is plain and the message does not come, walk half a metre towards the code while it stays in view: the movement measures it too. Put the 18 cm sign back afterwards; lining up at it gives no size message.

5. **Drift warning.** Line up at G-C02 in live mode and keep the phone still, pointing at the lane.
   - Hold the magnet against the back of the phone for 2 seconds and take it away. **Expect:** no message.
   - Hold it there for 8 seconds. **Expect:** "The arrows may have drifted. Point the camera at the next QR code." once (the compass moved, the tracking did not, so the two disagree). Take the magnet away and point at G-C02 to line up again.

### B8. Camera mode draws the lane only to the next turn

You need a route with a turn in a corridor, for example From the G-C02 sign, To Shop 1-105 (B1). Camera mode does not know where you are; it counts your strides from the line-up, so it draws the lane only as far as it can trust.

1. Open AR as in B1 and do **not** tap **⚡ Live 6-DoF AR**. Hold the camera about 1 m from G-C02 until "Aligned to G-C02.", then turn to face down the corridor with the phone upright.

   **Expect:** the lane runs along the corridor to the first turn and bends into the next corridor for only about 1.5 m. It does **not** go on through the wall into later corridors. The 3D view still shows the whole route.
2. Walk normally towards the turn, holding the phone upright.

   **Expect:** about 2 m before the turn the card changes to "Turn left …" (or right) and the lane does **not** jump forward: the bend stays where it was on the floor and comes closer as you walk. After the corner the lane shows the next corridor up to the turn after it.
3. Tap **⚡ Live 6-DoF AR** and line up at G-C02 again.

   **Expect:** live mode draws the whole route on this floor, because the phone tracks where it is.

### B9. Connect to Wall after a QR code (live tracking)

Use the printed **G-C02** sign on its wall (Create the data this file needs). Keep about 1 m of free floor in front of it.

1. Open AR as in B1 (From the G-C02 sign, To Shop 1-105) and tap **⚡ Live 6-DoF AR**. Hold the camera about 1 m from G-C02, straight on, until "Aligned to G-C02.".

**Expect:** a panel **QR code verified**, "Ground floor — Side corridor, west wall by the lift", the text "Place the back of your phone flat against the wall at the scanned QR code. Keep your phone upright and hold it still.", a small drawing of a phone on a wall, and the buttons **Connect to Wall** and **Continue without calibration**. The floor lane is **not** drawn yet; the badge says **Calibrating**.

2. Tap **Continue without calibration**. **Expect:** the panel closes, the lane is drawn from the code, and a button **Connect to Wall** stays at the bottom right.
3. Tap **Connect to Wall** at the bottom. **Expect:** "Connect to wall · G-C02", "Phone flat on the wall", a progress bar and **Cancel**; the status reads "Waiting for wall contact".
4. Walk to the code and press the back of the phone flat on the wall right next to the printed code (not on it), the phone upright, and keep still.

**Expect:** within about a second "Wall contact detected. Hold still" and the bar fills over about 1.5 seconds, then "Calibrating. Now take the phone off the wall and point it along the corridor." Take the phone away and point it along the corridor, not at the floor: "Checking that tracking is back…", then the toast "Calibration successful. Heading corrected by N°." (N is usually below 10) and the lane is drawn again. The bottom button now reads **Recalibrate**.

5. Look at G-C02 again from 1 m for 10 seconds. **Expect:** no new "Aligned to G-C02."; the line-up from the wall is kept (another code of the map would still line the view up).
6. **Refusals (each must not complete):** tap **Recalibrate** and try each in turn, then tap **Cancel**:
   - Put the phone face up on a table, camera covered. **Expect:** "Keep your phone upright"; nothing completes.
   - Cover the camera with your hand while pointing the phone along the corridor, a metre or more from the wall. **Expect:** "Move closer to the wall at G-C02"; nothing completes.
   - Press the phone flat on the wall next to the code but keep turning or tapping it. **Expect:** "Wall contact detected. Hold still" never finishes, or "The phone moved while touching. Hold it flat and still.".
   - Press it on a wall at right angles to the code's wall (a corner), near the code. **Expect:** "This wall does not face the way the QR code’s wall faces. Use the wall with the QR code.".
   - Switch off the room light (in a dark room the picture is dark all the time). Hold the phone in the air near the code, upright and still. **Expect:** nothing completes; darkness alone is never a touch.
7. **A failure and Try again.** Tap **Recalibrate**, press the phone on the wall until "Calibrating. Now take the phone off…", then keep it covered (hand over the camera) for 15 seconds. **Expect:** "Calibration could not be verified", "Tracking did not come back after the phone left the wall." with **Try again** and **Continue without calibration**; the lane from before is unchanged. Tap **Try again** and complete it as in step 4.
8. **Tracking reset.** Start **Recalibrate**, press the phone on the wall, then lock the screen for 5 seconds and unlock it (or press the phone face down on a table until tracking restarts). **Expect:** the calibration is not used; either "Tracking restarted while the phone was on the wall." and "Point your camera at the checkpoint", or the AR session ends and the camera view restarts. Never a lane drawn from the old line-up.

### B10. Measuring the heading error (live tracking)

This gives the numbers for the accuracy record. Do it at the G-C02 sign.

1. **Lay a reference line.** From the wall directly below the code, lay a straight tape line on the floor 5.5 m long, **at right angles to the wall** (use a set square, or a 3-4-5 triangle: 3 m along the wall, 4 m out, 5 m between their ends). Mark the point 0.5 m from the wall as **S** and 5.5 m from the wall as **E**.
2. **Turn on the diagnostics.** In the AR tab on the phone, tap the address bar, add `#debug` at the very end of the address and open it (the part after `#` never reaches the server, so the signed link still works within its 15 minutes). The box with `map position` appears. It stays on for this tab only; to keep it on, run `localStorage.setItem('ism-ar-debug', '1')` in the tab's console from the computer (<chrome://inspect/#devices> → **inspect**).
3. **QR only, three runs.** For each run: tap **✕**, open AR again as in B1, tap **⚡ Live 6-DoF AR**, line up at G-C02 from 1 m, tap **Continue without calibration**. Stand on **S** with the phone held upright at your chest, note `map position x … y …`, walk along the tape to **E** keeping the phone over the tape, and note the position again.
   - The code faces the direction of its yaw on the map; the walk should change the position only along that direction. Work out the sideways offset: with the code's yaw θ (degrees, from **QR codes** in the admin, or `QR … facing` in the box), sideways = |−(x₂−x₁)·sin θ + (y₂−y₁)·cos θ| in metres; write it in cm.
   - Heading error = atan(sideways ÷ distance walked), for example 17 cm over 5 m is about 2°.
4. **QR + Connect to Wall, three runs.** The same, but tap **Connect to Wall** and complete it as in B9 step 4 before walking from **S** to **E**. Also write down N from "Heading corrected by N°.".
5. Fill in the accuracy record. **Expect (what passes):** each run is written down. The page claims nothing; if the wall runs are not better than the QR-only runs on your phone, note it with the lighting and wall surface (glossy or patterned walls give poorer hit tests and pictures).

### B11. Connect to Wall in camera mode

1. Open AR as in B1 and do **not** tap **⚡ Live 6-DoF AR**. Hold the camera 1 m from G-C02 until "Aligned to G-C02.".

**Expect:** the lane is drawn at once (camera mode has no **QR code verified** panel) and **Connect to Wall** shows at the bottom right.

2. Tap it, press the back of the phone flat on the wall next to the code until the bar fills, then take it away and point along the corridor.

**Expect:** "Calibration successful. Heading corrected by N°." In camera mode the touch is told from the camera picture turning dark after being bright, together with the phone upright, still and facing the code's wall; covering the camera in the air does not complete it.

3. With the diagnostics box on (B10 step 2), lay the phone's long edge along the B10 tape line, camera pointing away from the wall, and read `facing …° (map yaw)`. The difference from the code's yaw is the camera-mode heading error; write it in the accuracy record (before and after the wall touch).

## Things that must be refused

| Who | Try | Expect |
|---|---|---|
| Visitor on a computer | <http://127.0.0.1:8000/malls/niagara-city-mall/map>, any route | No "View in AR" button |
| Visitor | Open an AR link from `ar-preview-link.php` 16 minutes after it was printed | 403, nothing shown |
| Visitor | In an AR link change `to=unit%3A1-105` to `to=unit%3AG-101` | 403 |
| Administrator | <http://127.0.0.1:8100/admin/api-keys>, **Revoke** the Smart Mall app key, then open a fresh AR link | "This AR link is no longer valid." and "Go back to the map and tap View in AR again." (create a new key and put it in `.env` afterwards) |
| Any other site | `curl.exe -s -D - -o NUL "<an AR link>"` | `Content-Security-Policy: … frame-ancestors 'none'`: no site may frame the AR page |
| Visitor | In AR, point the camera at a QR code that is not a sign of this mall (any other QR code) | "This QR code is not on this map." and no line-up |
| Visitor | Open AR on a floor where an advertisement or shop sign is marked **Hidden** (or placed on another/hidden floor) | That hidden or other-floor ad/sign does **not** appear in the AR overlay or mini-map |
| Visitor whose phone has not lined up at a code of this map before (site data cleared) | Tap **⚡ Live 6-DoF AR** without a QR code in view | No "Roughly lined up by the compass"; the page waits on "Point your camera at the checkpoint" |
| Visitor in live mode | Tap **🧭 Align** | The page asks for a QR code; the compass does not line the view up |
| Visitor in an app's built-in browser (A3 or B5) | Open an AR link there | The camera is **not** started on its own; "This page is open inside …" with **Open in Chrome** |
| Visitor in live mode at **Connect to Wall** | Cover the camera while the phone lies flat on a table, or in a dark room hold it in the air near the code | No calibration: "Keep your phone upright", or the status stays "Waiting for wall contact"; darkness alone is never a touch |
| Visitor in live mode at **Connect to Wall** | Press the phone on a wall at right angles to the code's wall, or stand more than a metre from the code | "This wall does not face the way the QR code’s wall faces…" or "Move closer to the wall at G-C02"; nothing changes |
| Visitor in live mode | Tracking restarts while the phone is on the wall (B9 step 8) | The calibration is not used and the old line-up is dropped; the page asks for a QR code again |
| Visitor | Calibration fails | The previous lane stays exactly as it was; **Try again** or **Continue without calibration** |
| Visitor on the phone over Wi-Fi by the computer's address (`http://192.168.x.x:8000`, no `adb reverse`) | Open the Map page | No "View in AR" button; an AR link opened that way says "AR needs a secure (https) address. Use the map instead." |

## If something looks wrong

- **No "View in AR" button on the phone:** check these.
  - Open the pages as `http://127.0.0.1:8000` through `adb reverse`, not by the computer's address.
  - Use Chrome, not another browser.
  - Install or update Google Play Services for AR.
  - Show a route first.
- **"AR could not start: …":** allow the camera for `127.0.0.1:8100` in Chrome's site settings, update Google Play Services for AR, and close other apps that use the camera.
- **"Hold still" never counts:**
  - Come closer (about half a metre).
  - Avoid glare on the paper.
  - Print at real size.
  - Check **Details** for "Camera pictures: not available"; if so, live mode cannot read codes on this phone: line up in camera mode (without **⚡ Live 6-DoF AR**).
- **The blue frame is beside the printed code:**
  - The print is not 18 cm wide (measure it), or the code hangs at a different height than 1.40 m. Fix it and line up again. In live mode the page measures the distance itself when the hit test finds the wall or you move while looking at the code; without either it trusts the width on the map.
  - Line up with **Connect to Wall** (B9) for comparison.
- **Arrows float above or sink below the floor:** the floor was not found ("Floor: not found" in **Details**). Tap **Exit**, **Start AR again** and move the phone over the floor longer.
- **No "Roughly lined up by the compass" in B7.2:** the phone must have lined up at a code of this map before, with the compass on (B7.1), in the last 60 days, and its readings must agree within 30°. Some phones send no compass readings during a live session; then the page waits for a QR code as before.
- **In camera mode the bend of the lane is a metre or two off the real corner:** camera mode counts strides of about 0.72 m, so short or long steps move it. Point at a QR code near the turn to line up again, or use **⚡ Live 6-DoF AR**, which places turns by tracking.
- **Connect to Wall never says "Wall contact detected":** the phone must be upright (back within 10° of vertical), still (turning slower than 5° a second), facing the code's wall within 30°, and the camera's last tracked place within 0.8 m of the code. Turn on the diagnostics box (B10 step 2) and read `back …°`, `turning …°/s` and `calibration … · reasons`. Phones that send no motion readings say "This phone does not report its tilt…".
- **"Tracking came back turned by N°, so the result was not used.":** the tracking frame moved while the camera was covered (common on glossy or plain walls). Try again with the phone pressed on a patterned part of the wall, or continue without calibration.
- **Connect to Wall is not offered at the bottom:** it shows only while guiding, after a QR code of this map lined the view up in the last 2 minutes (live mode), or with the gyroscope on (camera mode). Line up at a code again.
- **The map or AR page says it has expired:** the page's session lasts 240 minutes and links last 15. Go back to the map and tap **View in AR** again.
- **The phone cannot reach `127.0.0.1` after reconnecting the cable:** run the two `adb reverse` lines again.

## Result

Date: ____  Tester: ____  Phone and Chrome version: ____  Pass / Fail: ____  Notes: ____

### A revised floor level

As the map administrator at <http://127.0.0.1:8100/admin/maps>, click **Open 3D editor** on "the test map", copy the map id after `map=` in the address bar and open `http://127.0.0.1:8100/admin/maps/<map id>/end-points` (the **Points and paths** page; the Maps page no longer links it). On floor **1**, add a QR named **Landing** with code **1-C99**, x **7**, y **10**, facing **90**, height **1.4**. Import a revised copy of the setup package for the same mall with floor 1, its nodes and its exported wall codes raised by **1 m**, and publish. Open <http://127.0.0.1:8000/malls/niagara-city-mall/map> as a visitor. In the browser Network panel inspect the embed data response, then find **1-C99** in **qr_codes**. Its printed height must still read 1.4 m and its world z must equal the revised floor elevation plus 1.4 m. The old world elevation is a failure. Automated coverage is in ArDirectionsTest.
