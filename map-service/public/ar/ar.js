/**
 * Google Maps Indoor Live View style 3D AR navigation (ISM-65).
 * Opens the rear camera directly via getUserMedia and renders:
 *  - 3D perspective glowing floor path + flowing animated chevrons along the
 *    real mall route geometry (reactive to phone gyroscope/tilt)
 *  - 3D floating turn/connector beacons, destination pin, and nearby shop/facility AR tags
 *  - Live 2D corner mini-map radar showing current step position on the floor
 *  - Floating turn-by-turn HUD with Prev / Steps / Next controls
 */
import * as M from './ar-math.js?v=6';
import { CodeScanner } from './code-scanner.js?v=6';
import { XrSceneRenderer } from './xr-renderer.js';
import { WallCalibration } from './wall-calibration.js?v=1';

const config = JSON.parse(document.getElementById('ar-config').textContent);
const $ = (id) => document.getElementById(id);
const PREVIEW = location.hash === '#preview';

const ICONS = {
    ahead: '↑',
    left: '←',
    right: '→',
    'bear-left': '↖',
    'bear-right': '↗',
    back: '↶',
    up: '⇧',
    down: '⇩',
    arrive: '◎',
};

const TEXT = {
    en: {
        title: 'AR Live View',
        loading: 'Loading route…',
        toPlace: 'To {place}',
        tripSummary: '{metres} m · {minutes} min · {floors}',
        fromLabel: 'From',
        enableCamera: 'Enable camera',
        noCamera: 'Camera is unavailable on this device. Follow the 3D guide below.',
        permissionDenied: 'Camera access was denied. Tap Enable camera or follow the 3D guide below.',
        cameraFailed: 'Camera could not start ({reason}). Follow the 3D guide below.',
        inAppBrowser: 'This page is open inside {app}, which often blocks the camera. Open it in Chrome to use AR. The steps below work here too.',
        inAppBrowserGeneric: 'This page is open inside another app, which often blocks the camera. Open it in Chrome to use AR. The steps below work here too.',
        openInChrome: 'Open in Chrome',
        previewNote: 'AR preview mode — use Prev/Next or arrow keys.',
        noDestination: 'No destination was chosen. Go back to the map and choose where to go.',
        expired: 'This AR link has expired. Go back to the map and tap AR Navigation again.',
        noRoute: 'No route available: {reason}',
        noStartPoints: 'No starting points are on this map yet.',
        stepMeta: '{metres} · {floor} · Step {current} of {total}',
        stepMetaNoDist: '{floor} · Step {current} of {total}',
        nextPrefix: 'Next: {instruction}',
        routeSteps: 'Route steps',
        prev: '‹ Prev',
        next: 'Next ›',
        steps: 'Steps',
        qrNotOnMap: 'This QR code is not on this map.',
        alignedMsg: 'Aligned to {code}.',
        alignedCorridorMsg: 'Direction aligned to corridor.',
        backToMap: 'Back to map',
        verifiedEyebrow: 'QR code verified',
        verifiedTitle: '{floor} — {place}',
        wallOffer: 'Place the back of your phone flat against the wall at the scanned QR code. Keep your phone upright and hold it still.',
        wallConnect: 'Connect to Wall',
        wallSkip: 'Continue without calibration',
        wallRetry: 'Try again',
        wallCancel: 'Cancel',
        recalibrate: 'Recalibrate',
        wallEyebrow: 'Connect to wall · {code}',
        wallTitle: 'Phone flat on the wall',
        wall_waiting: 'Waiting for wall contact',
        wall_moveCloser: 'Move closer to the wall at {code}',
        wall_keepUpright: 'Keep your phone upright',
        wall_holdStill: 'Wall contact detected. Hold still',
        wall_wrongWall: 'This wall does not face the way the QR code’s wall faces. Use the wall with the QR code.',
        wall_unsteady: 'The phone moved while touching. Hold it flat and still.',
        wall_noGravity: 'This phone does not report its tilt, so the touch cannot be checked.',
        wall_noHeading: 'This phone does not share its gyroscope here, so the touch cannot be checked.',
        wall_lift: 'Calibrating. Now take the phone off the wall and point it along the corridor.',
        wall_checking: 'Checking that tracking is back…',
        wall_levelCamera: 'Point the camera along the corridor, not at the floor.',
        wallSuccess: 'Calibration successful.',
        wallSuccessDetail: 'Calibration successful. Heading corrected by {deg}°.',
        wallFailedTitle: 'Calibration could not be verified',
        wallFailedHint: 'Please try again, or continue with the QR code line-up.',
        wall_reset: 'Tracking restarted while the phone was on the wall.',
        wall_trackingMoved: 'Tracking came back turned by {deg}°, so the result was not used.',
        wall_trackingNotBack: 'Tracking did not come back after the phone left the wall.',
        wall_stillCovered: 'The camera still sees dark. Take the phone off the wall.',
        wall_notInFront: 'Afterwards the phone was not in front of that wall.',
        wall_contactTimeout: 'No wall contact was detected.',
        wallNeedQr: 'Point the camera at a QR code first, then connect to the wall.',
        trackingReset: 'Tracking restarted. Point the camera at a QR code again.',
        quickAlign: 'Quick align ahead',
        realign: 'Re-align',
        doneExit: 'Done · Back to map',
        stateStarting: 'Starting…',
        stateAligning: 'Align QR',
        stateLost: 'Tracking paused',
        stateFloorChange: 'Floor change',
        stateArrived: 'Arrived',
        stateCalibrating: 'Calibrating',
        alignEyebrow: 'Step 1 · Physical alignment',
        alignTitle: 'Point your camera at the checkpoint',
        alignHintQr: 'Aim at a printed mall QR sign (such as {code}) to lock arrows and doorway signs to the real corridor.',
        alignHintNoQr: 'No printed QR checkpoint is on this map yet. Point straight down the corridor and tap Quick align ahead.',
        alignHoldStill: 'Found {code} — hold still ({count}/3)…',
        alignedCompassMsg: 'Roughly lined up by the compass. Point at a QR code for an exact line-up.',
        qrSizeMsg: '{code} looks about {measured} cm wide, but the map says {map} cm. The camera measured the distance instead.',
        driftMsg: 'The arrows may have drifted. Point the camera at the next QR code.',
        lostEyebrow: 'Tracking paused',
        lostTitle: 'Tracking lost or camera covered',
        lostHint: '3D overlays are paused while keeping destination {place}. Tap Re-align to continue.',
        floorEyebrow: 'Floor transition',
        floorTitle: 'Go to {floor}',
        floorHint: 'Once you reach {floor}, scan a checkpoint QR there (or tap below) to switch floor arrows and signs.',
        floorConfirmBtn: 'I am on {floor} · Align',
        arrivedEyebrow: 'Destination reached',
        arrivedTitle: 'Arrived at {place}',
        arrivedHint: 'You have reached the linked entrance. Tap Done to release the camera.',
        enableXr: '⚡ Live 6-DoF AR',
        xrLive: '6-DoF LIVE',
        xrFailed: '6-DoF AR unavailable ({reason}). Using camera + compass.',
        offRouteLeft: '⚠ Off route — move left {metres} m back to path',
        offRouteRight: '⚠ Off route — move right {metres} m back to path',
        turnLeftCue: '← Turn left to follow route',
        turnRightCue: 'Turn right to follow route →',
        turnAroundCue: '↶ Turn around — route is behind you',
        voiceOn: 'Voice guidance on',
        voiceOff: 'Voice guidance off',
        voiceUnsupported: 'Voice guidance is not supported in this browser.',
        closeTab: 'You can close this tab to return to the map.',
        floorWord: 'Floor',
        shop: 'Shop',
        nearest: 'Nearest',
        types: {
            toilet: 'toilet',
            prayer_room: 'prayer room',
            atm: 'ATM',
            exit: 'exit',
            information: 'information desk',
            baby_care: 'baby care',
            first_aid: 'first aid',
            parking: 'parking',
        },
    },
    bn: {
        title: 'এআর লাইভ ভিউ',
        loading: 'পথ লোড হচ্ছে…',
        toPlace: 'গন্তব্য: {place}',
        tripSummary: '{metres} মি · {minutes} মি. · {floors}',
        fromLabel: 'শুরু',
        enableCamera: 'ক্যামেরা চালু করুন',
        noCamera: 'এই ডিভাইসে ক্যামেরা পাওয়া যায়নি। নিচের থ্রিডি নির্দেশনা অনুসরণ করুন।',
        permissionDenied: 'ক্যামেরার অনুমতি দেওয়া হয়নি। "ক্যামেরা চালু করুন" চাপুন অথবা নিচের নির্দেশনা দেখুন।',
        cameraFailed: 'ক্যামেরা চালু হয়নি ({reason})। নিচের থ্রিডি নির্দেশনা অনুসরণ করুন।',
        inAppBrowser: 'পাতাটি {app}-এর ভেতরে খোলা, যা প্রায়ই ক্যামেরা আটকে দেয়। এআর ব্যবহার করতে ক্রোমে খুলুন। নিচের ধাপগুলো এখানেও কাজ করে।',
        inAppBrowserGeneric: 'পাতাটি অন্য একটি অ্যাপের ভেতরে খোলা, যা প্রায়ই ক্যামেরা আটকে দেয়। এআর ব্যবহার করতে ক্রোমে খুলুন। নিচের ধাপগুলো এখানেও কাজ করে।',
        openInChrome: 'ক্রোমে খুলুন',
        previewNote: 'এআর প্রিভিউ মোড — আগের/পরের বাটন ব্যবহার করুন।',
        noDestination: 'কোনো গন্তব্য বেছে নেওয়া হয়নি। ম্যাপে ফিরে গিয়ে গন্তব্য বেছে নিন।',
        expired: 'এই এআর পাতার মেয়াদ শেষ। ম্যাপে ফিরে গিয়ে আবার এআর খুলুন।',
        noRoute: 'পথ পাওয়া যায়নি: {reason}',
        noStartPoints: 'এই ম্যাপে এখনো কোনো শুরুর স্থান নেই।',
        stepMeta: '{metres} · {floor} · ধাপ {current}/{total}',
        stepMetaNoDist: '{floor} · ধাপ {current}/{total}',
        nextPrefix: 'পরবর্তী: {instruction}',
        routeSteps: 'পথের ধাপসমূহ',
        prev: '‹ আগের',
        next: 'পরের ›',
        steps: 'ধাপ',
        qrNotOnMap: 'এই কিউআর কোডটি এই ম্যাপের নয়।',
        alignedMsg: '{code}-এর সাথে মেলানো হয়েছে।',
        alignedCorridorMsg: 'দিকনির্দেশনা করিডোরের সাথে মেলানো হয়েছে।',
        backToMap: 'ম্যাপে ফিরুন',
        verifiedEyebrow: 'কিউআর কোড যাচাই হয়েছে',
        verifiedTitle: '{floor} — {place}',
        wallOffer: 'স্ক্যান করা কিউআর কোডের দেয়ালে ফোনের পেছনের দিক সমানভাবে লাগিয়ে ধরুন। ফোন সোজা রাখুন এবং স্থির ধরে রাখুন।',
        wallConnect: 'দেয়ালে লাগান',
        wallSkip: 'ক্যালিব্রেশন ছাড়াই চালিয়ে যান',
        wallRetry: 'আবার চেষ্টা করুন',
        wallCancel: 'বাতিল',
        recalibrate: 'আবার ক্যালিব্রেট করুন',
        wallEyebrow: 'দেয়ালে লাগান · {code}',
        wallTitle: 'ফোন দেয়ালে সমানভাবে',
        wall_waiting: 'দেয়ালের স্পর্শের অপেক্ষা',
        wall_moveCloser: '{code}-এর দেয়ালের কাছে যান',
        wall_keepUpright: 'ফোন সোজা রাখুন',
        wall_holdStill: 'দেয়ালের স্পর্শ পাওয়া গেছে। স্থির ধরুন',
        wall_wrongWall: 'এই দেয়ালটি কিউআর কোডের দেয়ালের দিকে মুখ করা নয়। কিউআর কোড যে দেয়ালে আছে সেটি ব্যবহার করুন।',
        wall_unsteady: 'স্পর্শের সময় ফোন নড়েছে। সমানভাবে ও স্থির ধরুন।',
        wall_noGravity: 'এই ফোন তার কাত হওয়া জানায় না, তাই স্পর্শ যাচাই করা যাচ্ছে না।',
        wall_noHeading: 'এই ফোন এখানে জাইরোস্কোপের তথ্য দেয় না, তাই স্পর্শ যাচাই করা যাচ্ছে না।',
        wall_lift: 'ক্যালিব্রেট হচ্ছে। এবার ফোন দেয়াল থেকে সরিয়ে করিডোর বরাবর ধরুন।',
        wall_checking: 'ট্র্যাকিং ফিরেছে কিনা দেখা হচ্ছে…',
        wall_levelCamera: 'ক্যামেরা মেঝের দিকে নয়, করিডোর বরাবর ধরুন।',
        wallSuccess: 'ক্যালিব্রেশন সফল হয়েছে।',
        wallSuccessDetail: 'ক্যালিব্রেশন সফল হয়েছে। দিক {deg}° ঠিক করা হয়েছে।',
        wallFailedTitle: 'ক্যালিব্রেশন যাচাই করা যায়নি',
        wallFailedHint: 'আবার চেষ্টা করুন, অথবা কিউআর কোডের মেলানো দিয়েই চালিয়ে যান।',
        wall_reset: 'ফোন দেয়ালে থাকার সময় ট্র্যাকিং নতুন করে শুরু হয়েছে।',
        wall_trackingMoved: 'ট্র্যাকিং {deg}° ঘুরে ফিরেছে, তাই ফলাফল ব্যবহার করা হয়নি।',
        wall_trackingNotBack: 'ফোন দেয়াল থেকে সরানোর পর ট্র্যাকিং ফেরেনি।',
        wall_stillCovered: 'ক্যামেরা এখনো অন্ধকার দেখছে। ফোন দেয়াল থেকে সরান।',
        wall_notInFront: 'পরে ফোনটি সেই দেয়ালের সামনে ছিল না।',
        wall_contactTimeout: 'দেয়ালের কোনো স্পর্শ পাওয়া যায়নি।',
        wallNeedQr: 'আগে একটি কিউআর কোডের দিকে ক্যামেরা ধরুন, তারপর দেয়ালে লাগান।',
        trackingReset: 'ট্র্যাকিং নতুন করে শুরু হয়েছে। আবার একটি কিউআর কোডের দিকে ক্যামেরা ধরুন।',
        quickAlign: 'সামনে দ্রুত মেলান',
        realign: 'পুনরায় মেলান',
        doneExit: 'সম্পন্ন · ম্যাপে ফিরুন',
        stateStarting: 'চালু হচ্ছে…',
        stateAligning: 'কিউআর মেলান',
        stateLost: 'ট্র্যাকিং থেমেছে',
        stateFloorChange: 'তলা পরিবর্তন',
        stateArrived: 'পৌঁছেছেন',
        stateCalibrating: 'ক্যালিব্রেট হচ্ছে',
        alignEyebrow: 'ধাপ ১ · অবস্থান মেলানো',
        alignTitle: 'ক্যামেরাটি চেকপয়েন্টের দিকে ধরুন',
        alignHintQr: 'সঠিক করিডোর ও দোকানের সাইন দেখাতে প্রিন্ট করা কিউআর চিহ্নের ({code}) দিকে ধরুন।',
        alignHintNoQr: 'এই ম্যাপে এখনো কোনো প্রিন্ট করা কিউআর নেই। করিডোর বরাবর ধরে "সামনে দ্রুত মেলান" চাপুন।',
        alignHoldStill: '{code} পাওয়া গেছে — স্থির ধরুন ({count}/3)…',
        alignedCompassMsg: 'কম্পাস দিয়ে মোটামুটি মেলানো হয়েছে। ঠিকভাবে মেলাতে একটি কিউআর কোডের দিকে ক্যামেরা ধরুন।',
        qrSizeMsg: '{code} প্রায় {measured} সেমি চওড়া দেখাচ্ছে, কিন্তু ম্যাপে লেখা {map} সেমি। দূরত্ব ক্যামেরা নিজে মেপেছে।',
        driftMsg: 'তীরগুলো সরে গিয়ে থাকতে পারে। পরের কিউআর কোডের দিকে ক্যামেরা ধরুন।',
        lostEyebrow: 'ট্র্যাকিং থেমেছে',
        lostTitle: 'ক্যামেরা ঢাকা পড়েছে বা ট্র্যাকিং হারিয়েছে',
        lostHint: 'গন্তব্য ({place}) সংরক্ষিত আছে। আবার শুরু করতে "পুনরায় মেলান" চাপুন।',
        floorEyebrow: 'তলা পরিবর্তন',
        floorTitle: '{floor}-এ যান',
        floorHint: '{floor}-এ পৌঁছে সেখানকার কিউআর স্ক্যান করুন অথবা নিচের বাটনে চাপুন।',
        floorConfirmBtn: 'আমি {floor}-এ আছি · মেলান',
        arrivedEyebrow: 'গন্তব্যে পৌঁছেছেন',
        arrivedTitle: '{place}-এ পৌঁছেছেন',
        arrivedHint: 'আপনি নির্ধারিত প্রবেশপথে পৌঁছে গেছেন। ক্যামেরা বন্ধ করতে "সম্পন্ন" চাপুন।',
        enableXr: '⚡ লাইভ 6-DoF এআর',
        xrLive: '6-DoF লাইভ',
        xrFailed: '6-DoF এআর চালু করা যায়নি ({reason})। ক্যামেরা ও কম্পাস চালু আছে।',
        offRouteLeft: '⚠ পথের বাইরে — বামে {metres} মি সরুন',
        offRouteRight: '⚠ পথের বাইরে — ডানে {metres} মি সরুন',
        turnLeftCue: '← পথ অনুসরণ করতে বামে ঘুরুন',
        turnRightCue: 'পথ অনুসরণ করতে ডানে ঘুরুন →',
        turnAroundCue: '↶ পেছনে ঘুরুন — পথ আপনার পেছনে',
        voiceOn: 'ভয়েস নির্দেশনা চালু হয়েছে',
        voiceOff: 'ভয়েস নির্দেশনা বন্ধ হয়েছে',
        voiceUnsupported: 'এই ব্রাউজারে ভয়েস নির্দেশনা সমর্থিত নয়।',
        closeTab: 'ম্যাপে ফিরতে এই ট্যাবটি বন্ধ করতে পারেন।',
        floorWord: 'তলা',
        shop: 'দোকান',
        nearest: 'সবচেয়ে কাছের',
        types: {
            toilet: 'টয়লেট',
            prayer_room: 'নামাজের ঘর',
            atm: 'এটিএম',
            exit: 'বের হওয়ার পথ',
            information: 'তথ্য কেন্দ্র',
            baby_care: 'শিশু যত্ন কক্ষ',
            first_aid: 'প্রাথমিক চিকিৎসা',
            parking: 'পার্কিং',
        },
    },
};

const words = TEXT[config.lang] || TEXT.en;
const t = (key, values = {}) =>
    String(words[key] ?? TEXT.en[key] ?? key).replace(/\{(\w+)\}/g, (match, name) => (name in values ? values[name] : match));

const state = {
    data: null,
    floors: new Map(),
    nodes: new Map(),
    codesBySlug: new Map(),
    annotations: [],
    imageCache: new Map(),
    visibleArAnnotations: [],
    destination: '',
    from: config.from || '',
    route: null,
    lengths: null,
    starts: null,
    steps: [],
    stepIndex: 0,
    autoStep: null,      // The step the visitor's position last chose (see updateLiveNavigationFromMallPos)
    stream: null,
    qrTimer: null,
    qrBusy: false,
    qrAligned: null,     // { slug, at }: the QR code last lined up on, and when (camera and compass mode)
    qrForeign: null,     // Text of the last QR code that is not on this map (reported once)
    cameraActive: false,
    inAppBrowser: null,  // App whose built-in browser opened the page (see M.inAppBrowser)
    voiceEnabled: false,
    phase: 'starting', // starting | aligning | guiding | lost | floor_change | arrived | failed
    confirmedFloor: null,
    pendingFloor: null,
    // Full 360-degree 3D camera basis from DeviceOrientationEvent (zero gimbal lock)
    sensor: {
        active: false,
        rawBasis: null,
        smoothBasis: null,   // The basis the view turns by: the gyroscope's (deviceorientation) when the phone sends it
        compassBasis: null,  // The compass's basis (deviceorientationabsolute): north, but pulled by steel and magnets
        relativeSeen: false, // Gyroscope readings came: the view no longer follows the compass
        mallOffset: null,
        lastMiniMapMs: 0,
        absolute: false,     // The readings are compass headings (deviceorientationabsolute), not relative turns
        lastAt: 0,           // When the last reading came (performance.now)
        trackedAtReading: null, // Live mode: the tracked heading when that reading came
        gyroBasis: null,     // The last orientation reading without the compass (deviceorientation), for the wall touch
        gyroAt: 0,
        gravity: null,       // devicemotion: accelerometer with gravity, device frame (m/s²)
        accel: null,         // devicemotion: acceleration without gravity (m/s²)
        rotation: null,      // devicemotion: gyroscope { alpha, beta, gamma } in degrees per second
        motionAt: 0,
        yawTotal: null,      // The gyroscope's turning about the vertical, added up (radians)
        motionStamp: null,   // event.timeStamp of the last devicemotion event
    },
    // Connecting the phone to the wall at a QR code (ISM-203)
    wall: {
        calibration: null,   // The WallCalibration under way
        status: null,        // Its last status
        mode: null,          // 'xr' or 'camera'
        fix: null,           // What it started from (see currentWallFix)
        returnTo: null,      // The phase Cancel goes back to: 'verified' or 'guiding'
        luma: null,          // { mean, darkShare, p90, at }: brightness of the last camera picture read for it
        lumaAt: 0,
        result: null,        // The last successful calibration's result (for the diagnostics panel)
        failure: null,
        calibratedSlug: null, // The code the current line-up was calibrated at
        resetPending: false,  // The tracking frame was reset since the last sample
        debug: false,
        debugAt: -Infinity,
        lumaCanvas: null,
    },
    walk: {
        offsetM: 0,
        lastStepMs: 0,
    },
    xr: {
        supported: false,
        session: null,
        refSpace: null,
        hitSource: null,
        renderer: null,
        scanner: null,
        sightings: [],
        sightingSlug: null,
        lastCamMat: null,
        lastGoodPoseMs: 0,
        lastGuidingScanMs: 0, // Last QR look while guiding (live 6-DoF mode)
        alignedSlug: null,    // QR code last lined up on, and when (live 6-DoF mode)
        alignedAt: 0,
        domNodes: new Map(),
        goalChip: null,
        frame: null,         // { angle, offset } mapping static mall coords -> XR world
        alignedCode: null,   // Checkpoint code aligned to (e.g. G-L22) when aligned via QR
        floorLocked: false,
        liveMallPos: null,   // Latest 6-DoF { x, y, z } in mall coordinates
        liveYaw: null,       // Latest 6-DoF horizontal facing in mall coordinates
        startedAt: 0,        // When the session started (performance.now)
        wallHit: null,       // { point, normal, at }: the last hit test on a wall (for a code's real distance)
        codeScales: new Map(), // slug -> { scale, source }: printed width ÷ width on the map, as measured
        sizeWarned: new Set(), // Codes whose printed size was reported as differing from the map
        compassStart: false, // May line up roughly by the learned compass turn (session start, new floor)
        roughCompass: false, // Lined up by the compass only, not yet by a QR code
        drift: null,         // M.watchDrift state since the last line-up
        driftWarnedAt: 0,
        qrFix: null,         // The last QR line-up: { slug, code, centre, heading, eye, spreadDeg, ambiguous, at } (WebXR frame)
        headingSource: null, // What the line-up's facing came from: 'qr', 'wall', 'compass' or 'corridor'
        resetAt: 0,          // When the tracking frame was last reset
    },
    rafId: null,
};

function translate() {
    document.querySelectorAll('[data-t]').forEach((element) => {
        element.textContent = t(element.dataset.t);
    });
}

let toastTimer = null;
function toast(message) {
    const el = $('toast');
    el.textContent = message;
    el.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        el.hidden = true;
    }, 3200);
}

async function call(url, params) {
    const target = new URL(url, location.href);
    for (const [name, value] of Object.entries(params || {})) {
        if (Array.isArray(value)) value.forEach((item) => target.searchParams.append(`${name}[]`, item));
        else if (value !== null && value !== undefined && value !== '') target.searchParams.set(name, value);
    }
    const response = await fetch(target, {
        headers: { Accept: 'application/json', 'X-Embed-Token': config.token },
        credentials: 'omit',
    });
    const body = await response.json().catch(() => ({}));
    if (!response.ok) {
        const error = new Error(response.status === 401 ? t('expired') : body.message || response.statusText);
        error.reason = body.reason || `http_${response.status}`;
        throw error;
    }
    return body.data;
}

function floorName(code) {
    return state.floors.get(code)?.name ?? `${t('floorWord')} ${code}`;
}

function placeLabel(place) {
    const [kind, ...rest] = String(place || '').split(':');
    const value = rest.join(':');
    const places = state.data?.places || {};
    switch (kind) {
        case 'unit': {
            const sign = state.data?.signs?.[value];
            return sign ? `${sign} (${value})` : `${t('shop')} ${value}`;
        }
        case 'shop':
            return (places.shops || []).find((item) => item.shop_id === value)?.name ?? value;
        case 'facility':
            return value;
        case 'facility-id':
            return (places.facilities || []).find((item) => item.facility_id === value)?.name ?? value;
        case 'facility-type':
            return `${t('nearest')} ${words.types?.[value] ?? TEXT.en.types[value] ?? value.replace(/_/g, ' ')}`;
        case 'point':
            return (places.end_points || []).find((item) => item.key === value)?.name ?? value;
        case 'checkpoint': {
            const code = state.codesBySlug.get(value);
            return code ? code.label || code.checkpoint_code : value;
        }
        case 'node':
            return state.data?.labels?.[value] ?? value;
        default:
            return place || '';
    }
}

// ---- camera & optional passive QR refresh --------------------------------------

function showCameraPrompt(message, allowRetry = true) {
    $('camera-status').textContent = message;
    $('start-camera').hidden = !allowRetry;
    $('camera-prompt').hidden = false;
    setPhase('failed', { reason: message });
}

function hideCameraPrompt() {
    $('camera-prompt').hidden = true;
    if (!state.xr.session && state.phase === 'starting') {
        setPhase('guiding');
    } else if (!state.xr.session && state.phase === 'failed') {
        setPhase('guiding');
    }
}

function destinationUnitCode() {
    return typeof config.to === 'string' && config.to.startsWith('unit:') ? config.to.slice(5) : null;
}

function activeCheckpoint() {
    if (typeof state.from === 'string' && state.from.startsWith('checkpoint:')) {
        const found = state.codesBySlug.get(state.from.slice(11));
        if (found) return found;
    }
    const floor = state.pendingFloor || state.confirmedFloor || activeFloorSlice()?.floor;
    for (const code of state.codesBySlug.values()) {
        if (!floor || code.floor_code === floor) return code;
    }
    return state.codesBySlug.values().next().value || null;
}

function setPhase(phase, extra = {}) {
    state.phase = phase;
    const badge = $('cam-badge');
    const panel = $('align-panel');
    const eyebrow = $('align-eyebrow');
    const title = $('align-title');
    const hint = $('align-hint');
    const quickBtn = $('quick-align-btn');
    const realignBtn = $('realign-btn');
    const floorBtn = $('confirm-floor-btn');
    const doneBtn = $('done-ar-btn');

    if (badge) {
        badge.classList.remove('is-warn', 'is-bad');
        if (phase === 'starting') {
            badge.hidden = false;
            badge.textContent = t('stateStarting');
            badge.classList.add('is-warn');
        } else if (phase === 'aligning') {
            badge.hidden = false;
            badge.textContent = t('stateAligning');
            badge.classList.add('is-warn');
        } else if (phase === 'lost') {
            badge.hidden = false;
            badge.textContent = t('stateLost');
            badge.classList.add('is-bad');
        } else if (phase === 'floor_change') {
            badge.hidden = false;
            badge.textContent = t('stateFloorChange');
            badge.classList.add('is-warn');
        } else if (phase === 'arrived') {
            badge.hidden = false;
            badge.textContent = t('stateArrived');
        } else if (phase === 'verified' || phase === 'calibrating') {
            badge.hidden = false;
            badge.textContent = t('stateCalibrating');
            badge.classList.add('is-warn');
        } else if (phase === 'failed') {
            badge.hidden = true;
        } else {
            badge.hidden = !state.cameraActive && !state.xr.session;
            badge.textContent = state.xr.session ? t('xrLive') : 'LIVE';
        }
    }

    renderWallPanel();
    const recalBtn = $('recal-btn');
    if (recalBtn) {
        recalBtn.hidden = !(phase === 'guiding' && canCalibrate());
        recalBtn.textContent = state.wall.calibratedSlug ? t('recalibrate') : t('wallConnect');
    }

    if (!panel) return;
    panel.classList.remove('is-warn', 'is-arrived');
    if (quickBtn) quickBtn.hidden = true;
    if (realignBtn) realignBtn.hidden = true;
    if (floorBtn) floorBtn.hidden = true;
    if (doneBtn) doneBtn.hidden = true;

    if (phase === 'aligning') {
        const cp = activeCheckpoint();
        const hasQr = state.codesBySlug.size > 0;
        eyebrow.textContent = t('alignEyebrow');
        title.textContent = t('alignTitle');
        hint.textContent = extra.hint || (hasQr
            ? t('alignHintQr', { code: cp?.checkpoint_code || 'QR' })
            : t('alignHintNoQr'));
        if (quickBtn) quickBtn.hidden = false;
        panel.hidden = false;
    } else if (phase === 'lost') {
        panel.classList.add('is-warn');
        eyebrow.textContent = t('lostEyebrow');
        title.textContent = t('lostTitle');
        hint.textContent = t('lostHint', { place: state.destination || config.to || '' });
        if (realignBtn) realignBtn.hidden = false;
        panel.hidden = false;
    } else if (phase === 'floor_change') {
        const nextName = floorName(extra.nextFloor || state.pendingFloor || '');
        panel.classList.add('is-warn');
        eyebrow.textContent = t('floorEyebrow');
        title.textContent = t('floorTitle', { floor: nextName });
        hint.textContent = t('floorHint', { floor: nextName });
        if (floorBtn) {
            floorBtn.textContent = t('floorConfirmBtn', { floor: nextName });
            floorBtn.hidden = false;
        }
        panel.hidden = false;
    } else if (phase === 'arrived') {
        panel.classList.add('is-arrived');
        eyebrow.textContent = t('arrivedEyebrow');
        title.textContent = t('arrivedTitle', { place: state.destination || '' });
        hint.textContent = t('arrivedHint');
        if (doneBtn) doneBtn.hidden = false;
        panel.hidden = false;
    } else {
        panel.hidden = true;
    }
}

/**
 * Inside an app's built-in browser the camera is often refused: the camera is not started on its own,
 * and the visitor is offered Chrome (on Android) or a try anyway with Enable camera.
 */
function showInAppBrowserNotice(app) {
    const link = $('open-chrome');
    if (link && /Android/i.test(navigator.userAgent)) {
        link.href = M.chromeIntentUrl(location.href);
        link.hidden = false;
    }
    showCameraPrompt(app === 'app' ? t('inAppBrowserGeneric') : t('inAppBrowser', { app }), true);
}

async function startCamera() {
    if (!navigator.mediaDevices?.getUserMedia) {
        state.cameraActive = false;
        showCameraPrompt(t('noCamera'), false);
        return false;
    }

    stopCamera();
    try {
        let stream;
        try {
            stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' } },
                audio: false,
            });
        } catch (firstError) {
            if (firstError?.name === 'OverconstrainedError' || firstError?.name === 'NotFoundError') {
                stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
            } else {
                throw firstError;
            }
        }
        state.stream = stream;
        state.cameraActive = true;
        const video = $('camera');
        video.muted = true;
        video.playsInline = true;
        video.srcObject = stream;
        await video.play().catch(() => {});
        hideCameraPrompt();
        startQrWatch();
        return true;
    } catch (error) {
        state.cameraActive = false;
        const denied = error?.name === 'NotAllowedError' || error?.name === 'SecurityError';
        showCameraPrompt(
            denied ? t('permissionDenied') : t('cameraFailed', { reason: error?.message || error?.name || 'error' }),
            true
        );
        return false;
    }
}

function stopCamera() {
    clearInterval(state.qrTimer);
    state.qrTimer = null;
    state.qrBusy = false;
    state.cameraActive = false;
    $('cam-badge').hidden = true;
    if (state.stream) {
        state.stream.getTracks().forEach((track) => track.stop());
        state.stream = null;
    }
    const video = $('camera');
    if (video) video.srcObject = null;
}

/** After lining up on a QR code, the same code is not used again for this long (ms). */
const QR_REALIGN_MS = 6000;
/** While guiding in live 6-DoF mode, the camera picture is searched for QR codes this often (ms). */
const GUIDING_SCAN_MS = 900;

/**
 * Camera and compass mode: the camera picture is searched for QR codes all the time the camera is on.
 */
function startQrWatch() {
    clearInterval(state.qrTimer);
    if (!state.codesBySlug.size || typeof window.BarcodeDetector === 'undefined') return;

    let detector;
    try {
        detector = new window.BarcodeDetector({ formats: ['qr_code'] });
    } catch {
        return;
    }

    state.qrTimer = setInterval(async () => {
        const video = $('camera');
        if (state.qrBusy || !state.cameraActive || !video || video.readyState < 2) return;
        state.qrBusy = true;
        try {
            const found = await detector.detect(video);
            await handleCameraCodes(found, video.videoWidth, video.videoHeight, performance.now());
        } catch {
            // Ignore transient decode errors.
        } finally {
            state.qrBusy = false;
        }
    }, 850);
}

/**
 * Camera and compass mode: reads the QR codes BarcodeDetector found in the camera picture. A code of
 * this map lines the view up with it: the visitor stands in front of the code looking at it, so the
 * compass is turned to the code's facing (corrected for where the code is in the picture), the floor
 * becomes the code's floor and the route starts at the code. The same code is not used again for
 * QR_REALIGN_MS. A QR code that is not on this map is reported once.
 *
 * @returns {Promise<boolean>} whether the view was lined up
 */
async function handleCameraCodes(found, frameWidth, frameHeight, now) {
    for (const item of found || []) {
        const slug = M.slugFromCode(item.rawValue);
        const code = slug ? state.codesBySlug.get(slug) : null;
        if (!code) {
            if (item.rawValue && item.rawValue !== state.qrForeign) {
                state.qrForeign = item.rawValue;
                toast(t('qrNotOnMap'));
            }
            continue;
        }
        if (state.qrAligned?.slug === code.slug && now - state.qrAligned.at < QR_REALIGN_MS) {
            return false;
        }
        // While calibrating at a wall, and at the code the view was calibrated at, the code's rougher facing is not used.
        if (state.wall.calibration || state.wall.calibratedSlug === code.slug) {
            return false;
        }
        state.wall.calibratedSlug = null;
        state.qrAligned = { slug: code.slug, at: now };

        if (state.sensor.smoothBasis && code.qr) {
            // A phone's main camera sees about 63° across the long side of the picture and 48° across the short side.
            const fov = frameWidth > 0 && frameHeight > frameWidth ? 48 : 63;
            const heading = M.headingFacingCode(code.qr.yaw, M.codeCentreX(item), frameWidth, fov);
            state.sensor.mallOffset = M.wrapAngle(heading - state.sensor.smoothBasis.yaw);
            learnCompass(heading);
        }
        state.confirmedFloor = code.floor_code;
        state.pendingFloor = null;

        const place = `checkpoint:${code.slug}`;
        if (state.from !== place) {
            const select = $('from-select');
            if (select && [...select.options].some((o) => o.value === place)) select.value = place;
            await loadRoute(place);
        } else if (state.steps.length) {
            // Back at the start of the route: guide from its first step again.
            state.stepIndex = state.steps.length > 1 && state.steps[0].type === 'start' ? 1 : 0;
            renderStep();
        }
        if (state.phase === 'aligning' || state.phase === 'floor_change') setPhase('guiding');
        else if (state.phase === 'guiding') setPhase('guiding'); // Offers Connect to Wall for this code
        renderArScene(performance.now());
        toast(t('alignedMsg', { code: code.checkpoint_code }));
        return true;
    }
    return false;
}

// ---- 3D AR perspective route & floating landmarks canvas -----------------------

const arCanvas = $('ar-canvas');
// willReadFrequently forces reliable CPU-backed Skia compositing inside Chrome Android WebXR dom-overlay
// (avoids Chromium GPU SharedImageManager::ProduceSkia mailbox invalidation when entering immersive-ar).
const arCtx = arCanvas ? arCanvas.getContext('2d', { willReadFrequently: true }) : null;

function resizeArCanvas() {
    if (!arCanvas) return;
    const dpr = state.xr.session ? 1 : Math.min(2, window.devicePixelRatio || 1);
    const w = Math.max(1, Math.floor(window.innerWidth * dpr));
    const h = Math.max(1, Math.floor(window.innerHeight * dpr));
    if (arCanvas.width !== w || arCanvas.height !== h) {
        arCanvas.width = w;
        arCanvas.height = h;
    }
}

/**
 * Current visitor position (x, y, floorZ), corridor heading (rad) on the active
 * floor, and forward path polyline in exact mall coordinates.
 */
function activeFloorSlice() {
    const route = state.route;
    const step = state.steps[state.stepIndex];
    if (!route?.path?.length || !step) return null;

    const starts = state.starts || [];
    const startInfo = starts[state.stepIndex];
    let pathIndex = startInfo?.index ?? 0;
    pathIndex = Math.max(0, Math.min(pathIndex, route.path.length - 1));

    const currentPt = route.path[pathIndex];
    const floor = step.floor_code || currentPt.floor_code;
    const floorZ = Number(state.floors.get(floor)?.elevation_m ?? currentPt.position.z ?? 0);

    // Camera mode: the visitor is where the counted strides put them, measured from the step's start
    // (before it, too: the step card shows a turn from 2 m before it starts).
    let liveStart = null;
    if (state.walk.offsetM !== 0 && state.lengths?.length) {
        const along = Math.max(0, (startInfo?.at ?? 0) + state.walk.offsetM);
        const walkedPt = M.pointAt(route.path, state.lengths, along);
        if (walkedPt && walkedPt.floor_code === floor) {
            liveStart = { x: walkedPt.x, y: walkedPt.y, node_code: '' };
            let index = 0;
            while (index + 1 < route.path.length && (state.lengths[index + 1] ?? Infinity) <= along) index++;
            if (route.path[index].floor_code === floor) pathIndex = index;
        }
    }

    // Collect the ENTIRE floor path so static chevrons & static destination pin stay world-anchored
    const fullFloorPts = [];
    for (const pt of route.path) {
        if (pt.floor_code === floor) {
            fullFloorPts.push({ x: pt.position.x, y: pt.position.y, node_code: pt.node_code });
        }
    }

    // Collect forward points on the same floor from current position onward
    const forwardPts = [];
    if (liveStart) forwardPts.push(liveStart);
    for (let i = liveStart ? pathIndex + 1 : pathIndex; i < route.path.length; i++) {
        const pt = route.path[i];
        if (pt.floor_code !== floor && forwardPts.length > 0) break;
        if (pt.floor_code !== floor) continue;
        forwardPts.push({ x: pt.position.x, y: pt.position.y, node_code: pt.node_code });
    }

    // Visitor position: real 6-DoF WebXR mall pose when active, otherwise route step + stride offset
    let origin = state.xr.liveMallPos
        ? { x: state.xr.liveMallPos.x, y: state.xr.liveMallPos.y }
        : (forwardPts[0] ? { x: forwardPts[0].x, y: forwardPts[0].y } : { x: currentPt.position.x, y: currentPt.position.y });
    let heading = 0;
    const iconKey = M.stepIcon(step);

    const refStart = forwardPts[0] || origin;
    if (forwardPts.length >= 2) {
        // Look ~3.5 m down the corridor so tiny doorway stubs never skew the walking direction
        let target = forwardPts[forwardPts.length - 1];
        for (let i = 1; i < forwardPts.length; i++) {
            if (Math.hypot(forwardPts[i].x - refStart.x, forwardPts[i].y - refStart.y) >= 3.5) {
                target = forwardPts[i];
                break;
            }
        }
        heading = Math.atan2(target.y - refStart.y, target.x - refStart.x);
    } else if (pathIndex > 0 && route.path[pathIndex - 1].floor_code === floor) {
        const prev = route.path[pathIndex - 1].position;
        heading = Math.atan2(refStart.y - prev.y, refStart.x - prev.x);
        if (!state.xr.liveMallPos) {
            origin = { x: refStart.x - Math.cos(heading) * 3.5, y: refStart.y - Math.sin(heading) * 3.5 };
            forwardPts.unshift({ x: origin.x, y: origin.y, node_code: '' });
        }
    } else {
        forwardPts.push({ x: origin.x + 8, y: origin.y, node_code: '' });
    }

    const lastPt = route.path[route.path.length - 1];
    const goalOnFloor = lastPt.floor_code === floor
        ? { x: lastPt.position.x, y: lastPt.position.y, z: floorZ }
        : (fullFloorPts.length ? { x: fullFloorPts[fullFloorPts.length - 1].x, y: fullFloorPts[fullFloorPts.length - 1].y, z: floorZ } : null);
    const eye = { x: origin.x, y: origin.y, z: floorZ + 1.50 };

    // Lateral off-route distance & side (signed: >0 = visitor is to the LEFT of path, so move RIGHT)
    let offRouteDist = 0;
    let offRouteSide = 0;
    if (state.xr.liveMallPos && state.lengths?.length) {
        const loc = M.locate(route.path, state.lengths, floor, origin);
        if (loc) {
            offRouteDist = loc.distance;
            const nearestPt = M.pointAt(route.path, state.lengths, loc.along);
            const aheadPt = M.pointAt(route.path, state.lengths, Math.min(state.lengths[state.lengths.length - 1], loc.along + 1.5));
            const pathDx = aheadPt.x - nearestPt.x;
            const pathDy = aheadPt.y - nearestPt.y;
            const toVisX = origin.x - nearestPt.x;
            const toVisY = origin.y - nearestPt.y;
            // 2D cross product: >0 means visitor is LEFT of forward path -> move RIGHT
            offRouteSide = pathDx * toVisY - pathDy * toVisX;
        }
    }

    return { floor, floorZ, origin, eye, heading, forwardPts, fullFloorPts, step, iconKey, goalOnFloor, offRouteDist, offRouteSide };
}

/**
 * Current 3D camera basis in exact mall coordinates:
 * - On phones with DeviceOrientationEvent: full 360-degree 3D rotation matrix
 *   aligned to the corridor (zero gimbal lock, zero clamping).
 * - On desktop preview / devices without orientation sensors: upright view looking
 *   along the active corridor heading slightly tilted toward the floor.
 */
function activeCameraBasis(routeHeading) {
    if (state.sensor.active && state.sensor.smoothBasis) {
        if (state.sensor.mallOffset === null) {
            // A compass turn learned at this map's QR codes beats assuming the visitor faces along the route.
            const compass = compassHeading();
            const learned = compass === null ? null : M.compassTurn(savedCompassTurns(), Date.now());
            state.sensor.mallOffset = learned
                ? M.wrapAngle(compass + learned.turn - state.sensor.smoothBasis.yaw)
                : M.wrapAngle(routeHeading - state.sensor.smoothBasis.yaw);
        }
        return M.rotateBasisZ(state.sensor.smoothBasis, state.sensor.mallOffset);
    }
    return M.headingBasis(routeHeading, -0.10);
}

function drawRoundedPill(ctx, x, y, width, height, radius) {
    const r = Math.min(radius, width / 2, height / 2);
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + width, y, x + width, y + height, r);
    ctx.arcTo(x + width, y + height, x, y + height, r);
    ctx.arcTo(x, y + height, x, y, r);
    ctx.arcTo(x, y, x + width, y, r);
    ctx.closePath();
}

function renderArScene(timeMs, xrView = null) {
    if (!arCtx || !arCanvas) return;
    resizeArCanvas();
    const w = arCanvas.width;
    const h = arCanvas.height;
    const dpr = state.xr.session ? 1 : Math.min(2, window.devicePixelRatio || 1);
    const sec = timeMs / 1000;

    arCtx.clearRect(0, 0, w, h);

    const slice = activeFloorSlice();
    if (!slice) return;

    const { floor, floorZ, origin, eye, heading, forwardPts, fullFloorPts, step, iconKey, goalOnFloor, offRouteDist, offRouteSide } = slice;
    const basis = xrView ? null : activeCameraBasis(heading);
    const liveYaw = xrView && state.xr.liveYaw !== null ? state.xr.liveYaw : basis.yaw;
    const project = xrView && state.xr.frame
        ? (pt) => M.projectMallViaXr(pt, state.xr.frame, xrView.projectionMatrix, xrView.transform.inverse.matrix, w, h)
        : (pt) => M.projectMallPoint(pt, eye, basis, w, h, 60);

    // Clear "Where to move / Where NOT to move" live guidance banner
    const turnCue = $('turn-cue');
    const isOffRoute = offRouteDist > 1.75;
    if (turnCue) {
        const yawErr = M.wrapAngle(heading - liveYaw);
        if (isOffRoute) {
            turnCue.textContent = offRouteSide >= 0
                ? t('offRouteRight', { metres: Math.max(1, Math.round(offRouteDist)) })
                : t('offRouteLeft', { metres: Math.max(1, Math.round(offRouteDist)) });
            turnCue.classList.add('is-warn');
            turnCue.hidden = false;
        } else if ((state.sensor.active || Boolean(xrView)) && Math.abs(yawErr) > 0.85) {
            turnCue.textContent = Math.abs(yawErr) > 2.35
                ? t('turnAroundCue')
                : yawErr > 0 ? t('turnLeftCue') : t('turnRightCue');
            turnCue.classList.remove('is-warn');
            turnCue.hidden = false;
        } else {
            turnCue.hidden = true;
            turnCue.classList.remove('is-warn');
        }
    }

    // Build dense static floor path polyline (every 0.55 m) anchored to exact mall world coords
    const pathSource = fullFloorPts.length >= 2 ? fullFloorPts : forwardPts;
    const sampled = [];
    let totalDist = 0;
    for (let i = 0; i + 1 < pathSource.length; i++) {
        const a = pathSource[i];
        const b = pathSource[i + 1];
        const segLen = Math.hypot(b.x - a.x, b.y - a.y);
        if (segLen < 0.05) continue;
        const count = Math.max(1, Math.ceil(segLen / 0.55));
        const segHeading = Math.atan2(b.y - a.y, b.x - a.x);
        for (let k = 0; k < count; k++) {
            const frac = k / count;
            sampled.push({
                x: a.x + (b.x - a.x) * frac,
                y: a.y + (b.y - a.y) * frac,
                dist: totalDist + segLen * frac,
                segHeading,
            });
        }
        totalDist += segLen;
    }
    const lastPathPt = pathSource[pathSource.length - 1];
    if (lastPathPt) {
        const prevH = sampled.length ? sampled[sampled.length - 1].segHeading : heading;
        sampled.push({ x: lastPathPt.x, y: lastPathPt.y, dist: totalDist, segHeading: prevH });
    }

    // Find visitor's live distance along the static floor path so the wave flows strictly AHEAD of them
    let visitorAlong = 0;
    let bestSq = Infinity;
    for (const pt of sampled) {
        const sq = (pt.x - origin.x) ** 2 + (pt.y - origin.y) ** 2;
        if (sq < bestSq) {
            bestSq = sq;
            visitorAlong = pt.dist;
        }
    }

    // Camera mode guesses the visitor's place from counted strides: draw only to the next turn and a little past it.
    if (!xrView && state.starts?.length) {
        const walkedAlong = (state.starts[state.stepIndex]?.at ?? 0) + state.walk.offsetM;
        const limit = M.laneLimit(state.starts, state.stepIndex, walkedAlong, visitorAlong);
        while (sampled.length > 2 && sampled[sampled.length - 1].dist > limit) sampled.pop();
        totalDist = Math.min(totalDist, limit);
    }

    // 1. Subtle atmospheric floor grid when camera is off (preview/denied) in true mall coordinates
    if (!state.cameraActive && !xrView) {
        arCtx.save();
        arCtx.strokeStyle = 'rgba(56, 189, 248, 0.09)';
        arCtx.lineWidth = Math.max(1, dpr);
        const cf = Math.cos(heading), sf = Math.sin(heading);
        const cr = sf, sr = -cf;
        const gridPt = (along, across) => ({
            x: origin.x + cf * along + cr * across,
            y: origin.y + sf * along + sr * across,
            z: floorZ,
        });
        for (let d = 2; d <= 24; d += 2) {
            const l = project(gridPt(d, -8));
            const r = project(gridPt(d, 8));
            if (l.inFront && r.inFront) {
                arCtx.beginPath();
                arCtx.moveTo(l.x, l.y);
                arCtx.lineTo(r.x, r.y);
                arCtx.stroke();
            }
        }
        for (let rx = -6; rx <= 6; rx += 2) {
            const near = project(gridPt(1.5, rx));
            const far = project(gridPt(24, rx));
            if (near.inFront && far.inFront) {
                arCtx.beginPath();
                arCtx.moveTo(near.x, near.y);
                arCtx.lineTo(far.x, far.y);
                arCtx.stroke();
            }
        }
        arCtx.restore();
    }

    // 2. Walkable 3D floor lane & boundary rails (cyan = walk inside, red/amber rail = do not cross)
    const ribbonHalfW = 0.56;
    const isConnector = step.type === 'connector';
    const isArrive = step.type === 'arrive' || step.type === 'stop';
    const primaryRgb = isOffRoute ? '248, 113, 113' : isConnector ? '192, 132, 252' : isArrive ? '52, 211, 153' : '56, 189, 248';
    const accentRgb = isOffRoute ? '239, 68, 68' : isConnector ? '168, 85, 247' : isArrive ? '16, 185, 129' : '20, 184, 166';

    const leftEdge = [];
    const rightEdge = [];
    for (const pt of sampled) {
        if (pt.dist < visitorAlong - 0.5 || pt.dist > visitorAlong + 32) continue;
        const rx = Math.sin(pt.segHeading);
        const ry = -Math.cos(pt.segHeading);
        const pL = project({ x: pt.x - rx * ribbonHalfW, y: pt.y - ry * ribbonHalfW, z: floorZ });
        const pR = project({ x: pt.x + rx * ribbonHalfW, y: pt.y + ry * ribbonHalfW, z: floorZ });
        if (pL.inFront && pR.inFront && pL.depth <= 34 && pR.depth <= 34) {
            leftEdge.push(pL);
            rightEdge.push(pR);
        }
    }

    if (leftEdge.length >= 2) {
        arCtx.save();
        const grad = arCtx.createLinearGradient(0, h, 0, h * 0.42);
        grad.addColorStop(0, `rgba(${primaryRgb}, 0.30)`);
        grad.addColorStop(0.65, `rgba(${accentRgb}, 0.18)`);
        grad.addColorStop(1, `rgba(${primaryRgb}, 0.04)`);
        arCtx.fillStyle = grad;
        arCtx.beginPath();
        arCtx.moveTo(leftEdge[0].x, leftEdge[0].y);
        for (let i = 1; i < leftEdge.length; i++) arCtx.lineTo(leftEdge[i].x, leftEdge[i].y);
        for (let i = rightEdge.length - 1; i >= 0; i--) arCtx.lineTo(rightEdge[i].x, rightEdge[i].y);
        arCtx.closePath();
        arCtx.fill();

        // Left & right corridor guide rails (highlight the wrong-side rail in red if drifting off-route)
        arCtx.strokeStyle = isOffRoute && offRouteSide > 0 ? 'rgba(248, 113, 113, 0.92)' : `rgba(${primaryRgb}, 0.65)`;
        arCtx.lineWidth = 2.4 * dpr;
        arCtx.beginPath();
        arCtx.moveTo(leftEdge[0].x, leftEdge[0].y);
        for (let i = 1; i < leftEdge.length; i++) arCtx.lineTo(leftEdge[i].x, leftEdge[i].y);
        arCtx.stroke();

        arCtx.strokeStyle = isOffRoute && offRouteSide < 0 ? 'rgba(248, 113, 113, 0.92)' : `rgba(${primaryRgb}, 0.65)`;
        arCtx.beginPath();
        arCtx.moveTo(rightEdge[0].x, rightEdge[0].y);
        for (let i = 1; i < rightEdge.length; i++) arCtx.lineTo(rightEdge[i].x, rightEdge[i].y);
        arCtx.stroke();
        arCtx.restore();
    }

    // 3. Static world-anchored floor chevrons with a smooth FORWARD luminous pulse wave
    //    (anchored at fixed mall distances so chevrons never jump or moonwalk as you walk!)
    const spacing = 1.45;
    const waveCycleM = 14;
    const pulseFront = (sec * 5.2) % waveCycleM; // travels forward at 5.2 m/s toward destination
    const firstStaticD = Math.max(spacing, Math.ceil((visitorAlong + 0.8) / spacing) * spacing);
    const lastStaticD = Math.min(totalDist - 0.8, visitorAlong + 26);

    for (let d = firstStaticD; d <= lastStaticD; d += spacing) {
        const pt = interpolateSampled(sampled, d);
        if (!pt) continue;

        const fx = Math.cos(pt.segHeading), fy = Math.sin(pt.segHeading);
        const rx = fy, ry = -fx; // exact 90-deg CW right vector in mall +X/+Y frame
        const cw = 0.48;
        const cl = 0.42;
        const ct = 0.16;
        const z = floorZ + 0.04;

        const mallVerts = [
            { x: pt.x + fx * cl, y: pt.y + fy * cl, z },
            { x: pt.x - fx * (cl * 0.4) + rx * cw, y: pt.y - fy * (cl * 0.4) + ry * cw, z },
            { x: pt.x - fx * (cl * 0.4 + ct) + rx * (cw * 0.72), y: pt.y - fy * (cl * 0.4 + ct) + ry * (cw * 0.72), z },
            { x: pt.x + fx * (cl - ct * 1.45), y: pt.y + fy * (cl - ct * 1.45), z },
            { x: pt.x - fx * (cl * 0.4 + ct) - rx * (cw * 0.72), y: pt.y - fy * (cl * 0.4 + ct) - ry * (cw * 0.72), z },
            { x: pt.x - fx * (cl * 0.4) - rx * cw, y: pt.y - fy * (cl * 0.4) - ry * cw, z },
        ];

        const projected = mallVerts.map(project);
        if (projected.some((p) => !p.inFront || p.depth < 0.9 || p.depth > 28)) continue;

        // Forward-traveling Gaussian luminous surge along static chevrons (feet -> destination)
        const relAlong = (d - visitorAlong) % waveCycleM;
        let deltaWave = relAlong - pulseFront;
        if (deltaWave > waveCycleM / 2) deltaWave -= waveCycleM;
        if (deltaWave < -waveCycleM / 2) deltaWave += waveCycleM;
        const surge = Math.exp(-(deltaWave * deltaWave) / 4.2);

        const avgDepth = projected[0].depth;
        const nearFade = Math.min(1, Math.max(0.25, (avgDepth - 0.8) / 1.4));
        const farFade = Math.max(0.16, Math.min(1, 1.15 - avgDepth / 26));
        const alpha = (0.34 + 0.64 * surge) * nearFade * farFade;

        arCtx.save();
        arCtx.shadowColor = surge > 0.45 ? 'rgba(224, 242, 254, 0.95)' : `rgba(${primaryRgb}, 0.8)`;
        arCtx.shadowBlur = (10 + 14 * surge) * dpr;
        arCtx.fillStyle = surge > 0.65
            ? `rgba(224, 242, 254, ${Math.min(0.98, alpha + 0.18).toFixed(3)})`
            : `rgba(${primaryRgb}, ${alpha.toFixed(3)})`;
        arCtx.beginPath();
        arCtx.moveTo(projected[0].x, projected[0].y);
        for (let i = 1; i < projected.length; i++) arCtx.lineTo(projected[i].x, projected[i].y);
        arCtx.closePath();
        arCtx.fill();

        arCtx.strokeStyle = `rgba(255, 255, 255, ${(alpha * 0.85).toFixed(3)})`;
        arCtx.lineWidth = (1.3 + 0.9 * surge) * dpr;
        arCtx.stroke();
        arCtx.restore();
    }

    // 4. STATIC 3D Destination Beacon anchored permanently at the exact route ending point
    //    (Reserved FIRST so no other shop sign, facility, or ad can ever cover the selected destination!)
    const reservedBoxes = [];
    if (goalOnFloor) {
        const goalDist = Math.hypot(goalOnFloor.x - origin.x, goalOnFloor.y - origin.y);
        const base = project({ x: goalOnFloor.x, y: goalOnFloor.y, z: floorZ });
        const floatZ = floorZ + 1.65 + Math.sin(sec * 2.6) * 0.10;
        const head = project({ x: goalOnFloor.x, y: goalOnFloor.y, z: floatZ });

        if (base.inFront && head.inFront && base.depth >= 0.7 && base.depth <= 90) {
            arCtx.save();
            const endRgb = '16, 185, 129';
            const pulse = 1 + 0.22 * Math.sin(sec * 3.4);
            const rOuter = Math.max(12 * dpr, Math.min(54 * dpr, 0.65 * base.scale * pulse));

            arCtx.strokeStyle = `rgba(${endRgb}, 0.92)`;
            arCtx.lineWidth = 2.6 * dpr;
            arCtx.beginPath();
            arCtx.ellipse(base.x, base.y, rOuter, rOuter * 0.34, 0, 0, Math.PI * 2);
            arCtx.stroke();

            arCtx.fillStyle = `rgba(${endRgb}, 0.28)`;
            arCtx.beginPath();
            arCtx.ellipse(base.x, base.y, rOuter * 0.58, rOuter * 0.2, 0, 0, Math.PI * 2);
            arCtx.fill();

            const beamGrad = arCtx.createLinearGradient(base.x, base.y, head.x, head.y);
            beamGrad.addColorStop(0, `rgba(${endRgb}, 0.85)`);
            beamGrad.addColorStop(1, `rgba(${endRgb}, 0.14)`);
            arCtx.strokeStyle = beamGrad;
            arCtx.lineWidth = 3 * dpr;
            arCtx.beginPath();
            arCtx.moveTo(base.x, base.y);
            arCtx.lineTo(head.x, head.y);
            arCtx.stroke();

            const pinR = Math.max(15 * dpr, Math.min(30 * dpr, 0.42 * head.scale));
            arCtx.shadowColor = `rgba(${endRgb}, 0.92)`;
            arCtx.shadowBlur = 18 * dpr;
            arCtx.fillStyle = '#10b981';
            arCtx.beginPath();
            arCtx.arc(head.x, head.y, pinR, 0, Math.PI * 2);
            arCtx.fill();
            arCtx.strokeStyle = '#ffffff';
            arCtx.lineWidth = 2.4 * dpr;
            arCtx.stroke();

            arCtx.shadowBlur = 0;
            arCtx.fillStyle = '#ffffff';
            arCtx.font = `800 ${Math.round(pinR * 1.05)}px system-ui, sans-serif`;
            arCtx.textAlign = 'center';
            arCtx.textBaseline = 'middle';
            arCtx.fillText('◎', head.x, head.y + dpr * 0.5);

            const chipText = `${state.destination} · ${Math.max(1, Math.round(goalDist))} m`;
            arCtx.font = `750 ${Math.round(12 * dpr)}px system-ui, "Noto Sans", "Noto Sans Bengali", sans-serif`;
            const tw = arCtx.measureText(chipText).width;
            const pw = tw + 20 * dpr;
            const ph = 26 * dpr;
            const px = Math.max(12 * dpr, Math.min(w - pw - 12 * dpr, head.x - pw / 2));
            const py = Math.max(h * 0.24, head.y - pinR - ph - 8 * dpr);
            arCtx.fillStyle = 'rgba(6, 24, 20, 0.88)';
            arCtx.strokeStyle = 'rgba(52, 211, 153, 0.9)';
            arCtx.lineWidth = 1.6 * dpr;
            drawRoundedPill(arCtx, px, py, pw, ph, 13 * dpr);
            arCtx.fill();
            arCtx.stroke();
            arCtx.fillStyle = '#ecfdf5';
            arCtx.fillText(chipText, px + pw / 2, py + ph / 2 + dpr * 0.5);
            arCtx.restore();

            // Reserve destination chip + pin area so no other sign ever covers the destination
            reservedBoxes.push(
                { x: px, y: py, w: pw, h: ph },
                { x: head.x - pinR - 4 * dpr, y: head.y - pinR - 4 * dpr, w: (pinR + 4 * dpr) * 2, h: (pinR + 4 * dpr) * 2 }
            );
        }
    }

    // 5. Floating 3D Advertisements & Shop Signs restricted to active corridor segment (destination priority!)
    const placedBoxes = renderArAnnotations(floor, floorZ, origin, project, w, h, dpr, sec, pathSource, visitorAlong, reservedBoxes);

    // 6. Floating nearby mall shop & facility AR landmark pills (never cover destination or instructions)
    renderNearbyArTags(floor, floorZ, origin, project, w, h, dpr, placedBoxes);

    // 7. Keep 2D mini-map live position + live 360-degree heading cone synced (~20fps)
    if (timeMs - state.sensor.lastMiniMapMs >= 50) {
        state.sensor.lastMiniMapMs = timeMs;
        renderMiniMap(slice, liveYaw);
    }
}

function getCachedImage(url) {
    if (!url) return null;
    const existing = state.imageCache.get(url);
    if (existing) return existing.loaded ? existing.img : null;
    const img = new Image();
    const entry = { img, loaded: false };
    state.imageCache.set(url, entry);
    img.onload = () => { entry.loaded = true; };
    img.src = url;
    return null;
}

function truncateText(ctx, text, maxWidth) {
    if (!text) return '';
    if (ctx.measureText(text).width <= maxWidth) return text;
    let out = text;
    while (out.length > 1 && ctx.measureText(out + '…').width > maxWidth) {
        out = out.slice(0, -1);
    }
    return out + '…';
}

function renderArAnnotations(floor, floorZ, origin, project, w, h, dpr, sec, corridorPts = [], visitorAlong = 0, reservedBoxes = []) {
    const filtered = M.filterCorridorAnnotations(state.annotations, {
        floor,
        origin,
        corridorPts,
        visitorAlong,
        destinationUnit: destinationUnitCode(),
        destinationName: state.destination,
        maxLateralM: 7.5,
        maxForwardM: 32,
    });
    const items = [];
    for (const entry of filtered) {
        const { ann, dist } = entry;
        const lift = Math.max(1.3, Math.min(2.6, Number(ann.lift_m ?? 1.5)));
        const projHead = project({ x: ann.position.x, y: ann.position.y, z: floorZ + lift });
        const projBase = project({ x: ann.position.x, y: ann.position.y, z: floorZ });
        if (!projHead.inFront) continue;
        const angleOff = Math.atan2(Math.abs(projHead.right), projHead.depth);
        if ((state.sensor.active || Boolean(state.xr.session)) && angleOff > 1.28) continue;
        items.push({ ann, dist, projHead, projBase });
    }

    const placedBoxes = [...reservedBoxes];
    const renderedIds = [];
    const safeTop = h * 0.28;
    const safeBottom = h * 0.72;
    const maxCardW = Math.min(w * 0.42, 182 * dpr);

    for (let idx = 0; idx < items.length && renderedIds.length < 3; idx++) {
        const { ann, dist, projHead, projBase } = items[idx];
        const isAd = ann.kind === 'advertisement';
        const img = getCachedImage(ann.image);
        const bob = Math.sin(sec * 2.2 + idx * 1.4) * 4 * dpr;

        const hasThumb = Boolean(img);
        const pad = 8 * dpr;
        const thumbSize = hasThumb ? 34 * dpr : 0;
        const badgeText = isAd ? 'AD' : (ann.unit_code || 'SHOP');
        const distText = `${Math.max(1, Math.round(dist))} m`;
        const onScreen = projHead.inFront && projHead.x >= w * 0.08 && projHead.x <= w * 0.92;
        const sideDir = onScreen ? '' : (projHead.right < 0 ? '← ' : ' →');
        const metaLine = sideDir === '← ' ? `← ${distText}` : sideDir === ' →' ? `${distText} →` : distText;

        arCtx.save();
        arCtx.font = `750 ${Math.round(12 * dpr)}px system-ui, "Noto Sans", "Noto Sans Bengali", sans-serif`;
        const titleW = arCtx.measureText(ann.text || '').width;
        arCtx.font = `500 ${Math.round(10 * dpr)}px system-ui, "Noto Sans", "Noto Sans Bengali", sans-serif`;
        const subText = ann.subtitle || ann.shop_name || '';
        const subW = subText ? arCtx.measureText(subText).width : 0;

        const textColW = Math.min(maxCardW - pad * 2 - (hasThumb ? thumbSize + 8 * dpr : 0), Math.max(82 * dpr, titleW, subW));
        const cardW = pad * 2 + (hasThumb ? thumbSize + 8 * dpr : 0) + textColW;
        const cardH = (subText ? 50 : 40) * dpr;

        let cx;
        let cy;
        if (onScreen) {
            cx = projHead.x;
            cy = Math.max(safeTop + cardH / 2, Math.min(safeBottom - cardH / 2, projHead.y + bob));
        } else {
            const onRight = projHead.right >= 0;
            cx = onRight ? w - cardW / 2 - 10 * dpr : cardW / 2 + 10 * dpr;
            cy = safeTop + cardH / 2 + (idx % 2) * (cardH + 12 * dpr) + bob;
        }

        let px = Math.max(10 * dpr, Math.min(w - cardW - 10 * dpr, cx - cardW / 2));
        let py = Math.max(safeTop, Math.min(safeBottom - cardH, cy - cardH / 2));

        let fits = true;
        for (let attempt = 0; attempt < 5; attempt++) {
            const hit = placedBoxes.some(
                (b) => !(px + cardW + 8 * dpr < b.x || px > b.x + b.w + 8 * dpr || py + cardH + 8 * dpr < b.y || py > b.y + b.h + 8 * dpr)
            );
            if (!hit) break;
            py += cardH + 10 * dpr;
            if (py + cardH > safeBottom) {
                fits = false;
                break;
            }
        }
        if (!fits) {
            arCtx.restore();
            continue;
        }
        placedBoxes.push({ x: px, y: py, w: cardW, h: cardH });
        renderedIds.push(ann.id);

        const accentHex = isAd ? '#fbbf24' : '#34d399';
        const glowRgba = isAd ? 'rgba(251, 191, 36, 0.42)' : 'rgba(52, 211, 153, 0.38)';

        // Draw glowing 3D anchor stem down to the exact physical mall floor point
        if (projBase.inFront && onScreen && projBase.y > py + cardH && projBase.y < h * 0.88) {
            const stemX = Math.max(px + 14 * dpr, Math.min(px + cardW - 14 * dpr, projBase.x));
            const stemGrad = arCtx.createLinearGradient(stemX, py + cardH, projBase.x, projBase.y);
            stemGrad.addColorStop(0, accentHex);
            stemGrad.addColorStop(1, 'rgba(255, 255, 255, 0.12)');
            arCtx.strokeStyle = stemGrad;
            arCtx.lineWidth = 2 * dpr;
            arCtx.beginPath();
            arCtx.moveTo(stemX, py + cardH);
            arCtx.lineTo(projBase.x, projBase.y);
            arCtx.stroke();

            arCtx.fillStyle = accentHex;
            arCtx.beginPath();
            arCtx.arc(projBase.x, projBase.y, 4.5 * dpr, 0, Math.PI * 2);
            arCtx.fill();
        }

        // Glassmorphic AR Billboard Card
        arCtx.shadowColor = glowRgba;
        arCtx.shadowBlur = 14 * dpr;
        arCtx.fillStyle = isAd ? 'rgba(20, 18, 34, 0.86)' : 'rgba(9, 24, 34, 0.84)';
        arCtx.strokeStyle = accentHex;
        arCtx.lineWidth = 1.6 * dpr;
        drawRoundedPill(arCtx, px, py, cardW, cardH, 12 * dpr);
        arCtx.fill();
        arCtx.stroke();
        arCtx.shadowBlur = 0;

        arCtx.fillStyle = ann.background && ann.background !== '#ffffff' ? ann.background : accentHex;
        drawRoundedPill(arCtx, px + 3 * dpr, py + 7 * dpr, 3.5 * dpr, cardH - 14 * dpr, 2 * dpr);
        arCtx.fill();

        let textX = px + pad + 3 * dpr;
        if (hasThumb) {
            arCtx.save();
            drawRoundedPill(arCtx, textX, py + (cardH - thumbSize) / 2, thumbSize, thumbSize, 8 * dpr);
            arCtx.clip();
            arCtx.drawImage(img, textX, py + (cardH - thumbSize) / 2, thumbSize, thumbSize);
            arCtx.restore();
            textX += thumbSize + 8 * dpr;
        }

        const badgeY = py + 7 * dpr;
        arCtx.font = `800 ${Math.round(9 * dpr)}px system-ui, sans-serif`;
        const bw = arCtx.measureText(badgeText).width + 10 * dpr;
        const bh = 14 * dpr;
        arCtx.fillStyle = accentHex;
        drawRoundedPill(arCtx, textX, badgeY, bw, bh, 7 * dpr);
        arCtx.fill();
        arCtx.fillStyle = '#07111e';
        arCtx.textAlign = 'center';
        arCtx.textBaseline = 'middle';
        arCtx.fillText(badgeText, textX + bw / 2, badgeY + bh / 2 + 0.5 * dpr);

        arCtx.fillStyle = '#cbd5e1';
        arCtx.font = `700 ${Math.round(9.5 * dpr)}px system-ui, sans-serif`;
        arCtx.textAlign = 'left';
        arCtx.fillText(metaLine, textX + bw + 6 * dpr, badgeY + bh / 2 + 0.5 * dpr);

        arCtx.fillStyle = '#ffffff';
        arCtx.font = `750 ${Math.round(12 * dpr)}px system-ui, "Noto Sans", "Noto Sans Bengali", sans-serif`;
        arCtx.textBaseline = 'top';
        arCtx.fillText(truncateText(arCtx, ann.text || '', textColW - 2 * dpr), textX, badgeY + bh + 3 * dpr);

        if (subText) {
            arCtx.fillStyle = isAd ? '#fde68a' : '#a7f3d0';
            arCtx.font = `500 ${Math.round(10 * dpr)}px system-ui, "Noto Sans", "Noto Sans Bengali", sans-serif`;
            arCtx.fillText(truncateText(arCtx, subText, textColW - 2 * dpr), textX, badgeY + bh + 17 * dpr);
        }

        arCtx.restore();
    }

    state.visibleArAnnotations = renderedIds;
    return placedBoxes;
}

function interpolateSampled(sampled, dist) {
    if (!sampled.length) return null;
    for (let i = 0; i + 1 < sampled.length; i++) {
        const a = sampled[i];
        const b = sampled[i + 1];
        if (dist >= a.dist && dist <= b.dist) {
            const span = b.dist - a.dist;
            const frac = span > 1e-6 ? (dist - a.dist) / span : 0;
            return {
                x: a.x + (b.x - a.x) * frac,
                y: a.y + (b.y - a.y) * frac,
                segHeading: a.segHeading,
            };
        }
    }
    return sampled[sampled.length - 1];
}

function renderNearbyArTags(floor, floorZ, origin, project, w, h, dpr, existingBoxes = []) {
    const labels = state.data?.labels || {};
    const candidates = [];
    for (const node of state.data?.nodes || []) {
        if (node.floor !== floor) continue;
        const name = labels[node.code];
        if (!name || name === state.destination) continue;
        const dist = Math.hypot(node.x - origin.x, node.y - origin.y);
        if (dist < 2.5 || dist > 26) continue;
        const p = project({ x: node.x, y: node.y, z: floorZ + 1.8 });
        if (!p.inFront || p.depth < 2.5 || p.depth > 26 || p.x < w * 0.08 || p.x > w * 0.92) continue;
        candidates.push({ name, dist: Math.round(dist), p, type: node.type });
    }
    candidates.sort((a, b) => a.dist - b.dist);

    const placedBoxes = [...existingBoxes];
    let drawn = 0;
    for (const item of candidates) {
        if (drawn >= 2) break;
        const p = item.p;
        if (p.y < h * 0.30 || p.y > h * 0.68) continue;

        const text = `${item.name} · ${item.dist} m`;
        arCtx.save();
        arCtx.font = `650 ${Math.round(11 * dpr)}px system-ui, "Noto Sans", "Noto Sans Bengali", sans-serif`;
        const tw = arCtx.measureText(text).width;
        const pw = tw + 18 * dpr;
        const ph = 24 * dpr;
        const px = Math.max(10 * dpr, Math.min(w - pw - 10 * dpr, p.x - pw / 2));
        const py = p.y - ph / 2;

        const overlaps = placedBoxes.some(
            (b) => !(px + pw + 8 * dpr < b.x || px > b.x + b.w + 8 * dpr || py + ph + 6 * dpr < b.y || py > b.y + b.h + 6 * dpr)
        );
        if (overlaps) {
            arCtx.restore();
            continue;
        }
        placedBoxes.push({ x: px, y: py, w: pw, h: ph });

        arCtx.fillStyle = 'rgba(9, 20, 34, 0.76)';
        arCtx.strokeStyle = item.type === 'facility' ? 'rgba(251, 146, 60, 0.7)' : 'rgba(52, 211, 153, 0.7)';
        arCtx.lineWidth = 1.25 * dpr;
        drawRoundedPill(arCtx, px, py, pw, ph, 12 * dpr);
        arCtx.fill();
        arCtx.stroke();

        arCtx.fillStyle = '#f1f5f9';
        arCtx.textAlign = 'center';
        arCtx.textBaseline = 'middle';
        arCtx.fillText(text, px + pw / 2, py + ph / 2 + dpr * 0.5);
        arCtx.restore();
        drawn++;
    }
}

// ---- live 2D corner mini-map radar ---------------------------------------------

function renderMiniMap(sliceArg = null, liveYawArg = null) {
    const canvas = $('minimap');
    const wrap = $('minimap-wrap');
    if (!canvas || !wrap) return;
    const slice = sliceArg || activeFloorSlice();
    if (!slice || !state.route?.path?.length) {
        wrap.hidden = true;
        return;
    }

    wrap.hidden = false;
    $('minimap-floor').textContent = slice.floor;

    const ctx = canvas.getContext('2d');
    const w = canvas.width;
    const h = canvas.height;
    ctx.clearRect(0, 0, w, h);

    const floorPath = state.route.path.filter((p) => p.floor_code === slice.floor);
    const pts = floorPath.map((p) => p.position);
    if (!pts.length) return;

    let minX = Infinity, maxX = -Infinity, minY = Infinity, maxY = -Infinity;
    for (const p of pts) {
        if (p.x < minX) minX = p.x;
        if (p.x > maxX) maxX = p.x;
        if (p.y < minY) minY = p.y;
        if (p.y > maxY) maxY = p.y;
    }
    if (slice.origin) {
        minX = Math.min(minX, slice.origin.x);
        maxX = Math.max(maxX, slice.origin.x);
        minY = Math.min(minY, slice.origin.y);
        maxY = Math.max(maxY, slice.origin.y);
    }
    const pad = Math.max(4, Math.max(maxX - minX, maxY - minY) * 0.25);
    minX -= pad; maxX += pad; minY -= pad; maxY += pad;
    const span = Math.max(6, maxX - minX, maxY - minY);
    const cxWorld = (minX + maxX) / 2;
    const cyWorld = (minY + maxY) / 2;
    const scale = (w * 0.78) / span;
    const toPx = (x, y) => [w / 2 + (x - cxWorld) * scale, h / 2 - (y - cyWorld) * scale];

    ctx.strokeStyle = 'rgba(148, 163, 184, 0.28)';
    ctx.lineWidth = 3;
    ctx.lineCap = 'round';
    for (const [aCode, bCode, edgeFloor] of state.data?.edges || []) {
        if (edgeFloor !== slice.floor) continue;
        const a = state.nodes.get(aCode);
        const b = state.nodes.get(bCode);
        if (!a || !b) continue;
        const [ax, ay] = toPx(a.x, a.y);
        const [bx, by] = toPx(b.x, b.y);
        ctx.beginPath();
        ctx.moveTo(ax, ay);
        ctx.lineTo(bx, by);
        ctx.stroke();
    }

    ctx.strokeStyle = '#38bdf8';
    ctx.lineWidth = 5;
    ctx.lineJoin = 'round';
    ctx.beginPath();
    floorPath.forEach((p, idx) => {
        const [px, py] = toPx(p.position.x, p.position.y);
        if (idx === 0) ctx.moveTo(px, py);
        else ctx.lineTo(px, py);
    });
    ctx.stroke();

    for (const ann of state.annotations) {
        if (ann.floor_code !== slice.floor || !ann.position) continue;
        const [ax, ay] = toPx(ann.position.x, ann.position.y);
        ctx.fillStyle = ann.kind === 'advertisement' ? '#fbbf24' : '#34d399';
        ctx.beginPath();
        ctx.arc(ax, ay, 4.5, 0, Math.PI * 2);
        ctx.fill();
    }

    // Static destination pin (emerald/rose target)
    const endPt = floorPath[floorPath.length - 1].position;
    const [ex, ey] = toPx(endPt.x, endPt.y);
    ctx.fillStyle = '#10b981';
    ctx.beginPath();
    ctx.arc(ex, ey, 7, 0, Math.PI * 2);
    ctx.fill();
    ctx.strokeStyle = '#fff';
    ctx.lineWidth = 2.5;
    ctx.stroke();

    // Live visitor dot + LIVE 360-degree facing cone (tracks real phone rotation!)
    const coneYaw = liveYawArg !== null ? liveYawArg : slice.heading;
    const [ux, uy] = toPx(slice.origin.x, slice.origin.y);
    ctx.save();
    ctx.translate(ux, uy);
    ctx.rotate(-coneYaw);
    const cone = ctx.createRadialGradient(0, 0, 2, 0, 0, 30);
    cone.addColorStop(0, 'rgba(56, 189, 248, 0.72)');
    cone.addColorStop(1, 'rgba(56, 189, 248, 0)');
    ctx.fillStyle = cone;
    ctx.beginPath();
    ctx.moveTo(0, 0);
    ctx.arc(0, 0, 30, -0.55, 0.55);
    ctx.closePath();
    ctx.fill();
    ctx.restore();

    ctx.fillStyle = '#38bdf8';
    ctx.beginPath();
    ctx.arc(ux, uy, 7, 0, Math.PI * 2);
    ctx.fill();
    ctx.strokeStyle = '#fff';
    ctx.lineWidth = 3;
    ctx.stroke();
}

function startArLoop() {
    if (state.rafId !== null) return;
    const tick = (now) => {
        if (!state.xr.session) {
            feedCameraWall(performance.now());
            renderWallDebug(performance.now());
            renderArScene(now, null);
        }
        state.rafId = requestAnimationFrame(tick);
    };
    state.rafId = requestAnimationFrame(tick);
}

// ---- Chrome WebXR 6-DoF ARCore SLAM (zero paid SDK!) ---------------------------

async function checkXrSupport() {
    if (PREVIEW || typeof navigator === 'undefined' || !navigator.xr?.isSessionSupported) return;
    try {
        const ok = await navigator.xr.isSessionSupported('immersive-ar');
        state.xr.supported = Boolean(ok);
        const btn = $('xr-btn');
        if (btn && ok) btn.hidden = false;
    } catch {
        state.xr.supported = false;
    }
}

function updateLiveNavigationFromMallPos(mallPos) {
    if (!state.route?.path?.length || !state.lengths?.length || !state.starts?.length) return;
    const currentStep = state.steps[state.stepIndex];
    const floor = currentStep?.floor_code || state.route.path[0].floor_code;
    const loc = M.locate(state.route.path, state.lengths, floor, mallPos);
    if (!loc) return;

    const totalLen = state.lengths[state.lengths.length - 1] || 0;
    const remaining = Math.max(0, Math.round(totalLen - loc.along));
    // The step card follows where the visitor is: the step being walked now, the next one from 2 m
    // before it starts, and back again when a new line-up puts the visitor earlier on the route.
    // It changes only when the position moves into another step, so Next and Prev still work between.
    const current = remaining <= 2.0
        ? { number: state.steps.length - 1 }
        : M.currentStep(state.starts, loc.along);
    if (current && current.number !== state.autoStep) {
        state.autoStep = current.number;
        if (current.number !== state.stepIndex) {
            const forward = current.number > state.stepIndex;
            const stepObj = state.steps[current.number];
            const afterStep = state.steps[current.number + 1];
            state.stepIndex = current.number;
            renderStep();
            // renderStep starts the counted strides again at the step's start; keep where the visitor is.
            if (!state.xr.session) state.walk.offsetM = loc.along - (state.starts[current.number]?.at ?? loc.along);
            if (state.xr.session && forward && stepObj?.type === 'connector' && afterStep?.floor_code && afterStep.floor_code !== floor) {
                state.pendingFloor = afterStep.floor_code;
                setPhase('floor_change', { nextFloor: afterStep.floor_code });
            } else if (state.xr.session && (stepObj?.type === 'arrive' || stepObj?.type === 'stop')) {
                setPhase('arrived');
            } else if (state.phase === 'arrived') {
                setPhase('guiding');
            }
            return;
        }
    }

    // Smoothly update remaining distance readout live as you walk
    if (currentStep) {
        const floorLabel = currentStep.floor_code ? floorName(currentStep.floor_code) : '';
        $('meta').textContent = t('stepMeta', {
            metres: `${remaining} m`,
            floor: floorLabel,
            current: state.stepIndex + 1,
            total: state.steps.length,
        });
        if (totalLen > 0) {
            const pct = Math.max(5, Math.min(100, Math.round((loc.along / totalLen) * 100)));
            $('progress-fill').style.width = `${pct}%`;
        }
    }
}

function clearXrDomBillboards() {
    const host = $('ar-billboards');
    if (host) host.innerHTML = '';
    state.xr.domNodes.clear();
    state.xr.goalChip = null;
}

function buildSampledFloorPath(slice) {
    const pathSource = slice.fullFloorPts.length >= 2 ? slice.fullFloorPts : slice.forwardPts;
    const sampled = [];
    let totalDist = 0;
    for (let i = 0; i + 1 < pathSource.length; i++) {
        const a = pathSource[i];
        const b = pathSource[i + 1];
        const segLen = Math.hypot(b.x - a.x, b.y - a.y);
        if (segLen < 0.05) continue;
        const count = Math.max(1, Math.ceil(segLen / 0.55));
        const segHeading = Math.atan2(b.y - a.y, b.x - a.x);
        for (let k = 0; k < count; k++) {
            const frac = k / count;
            sampled.push({
                x: a.x + (b.x - a.x) * frac,
                y: a.y + (b.y - a.y) * frac,
                dist: totalDist + segLen * frac,
                segHeading,
            });
        }
        totalDist += segLen;
    }
    const lastPathPt = pathSource[pathSource.length - 1];
    if (lastPathPt) {
        const prevH = sampled.length ? sampled[sampled.length - 1].segHeading : slice.heading;
        sampled.push({ x: lastPathPt.x, y: lastPathPt.y, dist: totalDist, segHeading: prevH });
    }
    let visitorAlong = 0;
    let bestSq = Infinity;
    for (const pt of sampled) {
        const sq = (pt.x - slice.origin.x) ** 2 + (pt.y - slice.origin.y) ** 2;
        if (sq < bestSq) {
            bestSq = sq;
            visitorAlong = pt.dist;
        }
    }
    return { sampled, totalDist, visitorAlong };
}

function syncXrDomBillboards(view, slice, floorAnns) {
    const host = $('ar-billboards');
    if (!host || !state.xr.frame) return;
    const w = window.innerWidth || 400;
    const h = window.innerHeight || 800;
    const project = (pt) => M.projectMallViaXr(pt, state.xr.frame, view.projectionMatrix, view.transform.inverse.matrix, w, h);

    const placed = [];

    // 1. Static destination label chip ALWAYS has top priority (placed & reserved first!)
    if (slice.goalOnFloor) {
        if (!state.xr.goalChip) {
            const chip = document.createElement('div');
            chip.className = 'ar-goal-chip';
            host.appendChild(chip);
            state.xr.goalChip = chip;
        }
        const chip = state.xr.goalChip;
        const p = project({ x: slice.goalOnFloor.x, y: slice.goalOnFloor.y, z: slice.floorZ + 2.35 });
        if (p.inFront && p.depth >= 0.7 && p.depth <= 90 && p.x > -80 && p.x < w + 80) {
            const goalDist = Math.max(1, Math.round(Math.hypot(slice.goalOnFloor.x - slice.origin.x, slice.goalOnFloor.y - slice.origin.y)));
            chip.textContent = `◎ ${state.destination} · ${goalDist} m`;
            const px = Math.max(12, Math.min(w - 190, p.x - 90));
            const py = Math.max(h * 0.24, Math.min(h * 0.72, p.y - 14));
            chip.style.transform = `translate3d(${px.toFixed(1)}px, ${py.toFixed(1)}px, 0)`;
            chip.hidden = false;
            placed.push({ x: px, y: py, w: 185, h: 32 });
        } else {
            chip.hidden = true;
        }
    }

    // 2. Native HTML billboards for corridor-filtered Advertisements & Shop Signs (destination priority!)
    const activeIds = new Set();
    let shownCount = 0;
    for (const ann of floorAnns) {
        if (shownCount >= 3) break;
        const dist = Math.hypot(ann.position.x - slice.origin.x, ann.position.y - slice.origin.y);
        const lift = Math.max(1.3, Math.min(2.6, Number(ann.lift_m ?? 1.5)));
        const p = project({ x: ann.position.x, y: ann.position.y, z: slice.floorZ + lift + 0.25 });
        const angleOff = Math.atan2(Math.abs(p.right), p.depth);
        if (!p.inFront || angleOff > 1.22) continue;

        let el = state.xr.domNodes.get(ann.id);
        if (!el) {
            el = document.createElement('div');
            el.className = `ar-billboard${ann.kind === 'advertisement' ? ' is-ad' : ''}`;
            if (ann.image) {
                const img = document.createElement('img');
                img.src = ann.image;
                img.alt = '';
                el.appendChild(img);
            }
            const body = document.createElement('div');
            body.className = 'ar-bb-body';
            const meta = document.createElement('div');
            meta.className = 'ar-bb-meta';
            const badge = document.createElement('span');
            badge.className = 'ar-bb-badge';
            badge.textContent = ann.kind === 'advertisement' ? 'AD' : (ann.unit_code || 'SHOP');
            const distEl = document.createElement('span');
            distEl.className = 'ar-bb-dist';
            meta.append(badge, distEl);
            const title = document.createElement('div');
            title.className = 'ar-bb-title';
            title.textContent = ann.text || '';
            body.append(meta, title);
            const subText = ann.subtitle || ann.shop_name || '';
            if (subText) {
                const sub = document.createElement('div');
                sub.className = 'ar-bb-sub';
                sub.textContent = subText;
                body.appendChild(sub);
            }
            el.appendChild(body);
            host.appendChild(el);
            state.xr.domNodes.set(ann.id, el);
        }

        const cardW = 186;
        const cardH = 54;
        let px = Math.max(10, Math.min(w - cardW - 10, p.x - cardW / 2));
        let py = Math.max(h * 0.28, Math.min(h * 0.70 - cardH, p.y - cardH / 2));
        let fits = true;
        for (let k = 0; k < 4; k++) {
            const hit = placed.some((b) => !(px + cardW + 8 < b.x || px > b.x + b.w + 8 || py + cardH + 8 < b.y || py > b.y + b.h + 8));
            if (!hit) break;
            py += cardH + 10;
            if (py + cardH > h * 0.72) {
                fits = false;
                break;
            }
        }
        if (!fits) continue;
        placed.push({ x: px, y: py, w: cardW, h: cardH });
        const distSpan = el.querySelector('.ar-bb-dist');
        if (distSpan) distSpan.textContent = `${Math.max(1, Math.round(dist))} m`;
        el.style.transform = `translate3d(${px.toFixed(1)}px, ${py.toFixed(1)}px, 0)`;
        el.hidden = false;
        activeIds.add(ann.id);
        shownCount++;
    }

    for (const [id, el] of state.xr.domNodes.entries()) {
        if (!activeIds.has(id)) el.hidden = true;
    }
    state.visibleArAnnotations = [...activeIds];
}

// ---- the compass beside live tracking (ISM-204) -----------------------------

const COMPASS_KEY = `ism-ar-compass:${config.mapId}`;

/**
 * The camera's compass heading (radians, counterclockwise from east), or null: no compass, or the camera
 * pointing at the floor or ceiling. Chrome sends a reading only when the phone turns, so a phone held still
 * keeps its last one. In live mode an older reading counts only while tracking shows the phone has not
 * turned since it came (more than 3°): some phones stop sending readings during a WebXR session.
 */
function compassHeading() {
    const basis = state.sensor.compassBasis;
    if (!state.sensor.absolute || !basis || Math.abs(basis.forward[2]) > 0.8) return null;
    if (state.xr.session && performance.now() - state.sensor.lastAt > 1000) {
        const then = state.sensor.trackedAtReading;
        const now = state.xr.lastCamMat ? trackedHeading(state.xr.lastCamMat) : null;
        if (then === null || now === null || Math.abs(M.wrapAngle(now - then)) > 3 * M.DEG) return null;
    }
    return basis.yaw;
}

/** WebXR heading of a camera (radians), or null when it points at the floor or ceiling. */
function trackedHeading(camMat) {
    const forward = [-camMat[8], 0, -camMat[10]];
    return Math.hypot(forward[0], forward[2]) > 0.6 ? M.headingOf(forward) : null;
}

function savedCompassTurns() {
    try {
        return JSON.parse(localStorage.getItem(COMPASS_KEY) || '[]');
    } catch {
        return [];
    }
}

/** After a QR line-up: remember on this phone how the compass sits against the map (the map has no north). */
function learnCompass(mallHeading) {
    const compass = compassHeading();
    if (compass === null || !Number.isFinite(mallHeading)) return;
    try {
        localStorage.setItem(COMPASS_KEY, JSON.stringify(M.learnCompassTurn(savedCompassTurns(), mallHeading - compass, Date.now())));
    } catch {}
}

/** Live mode before any QR code: line up by the compass and the learned turn, at the start of the route's current floor. */
function tryCompassStart(camMat) {
    const compass = compassHeading();
    const learned = M.compassTurn(savedCompassTurns(), Date.now());
    const slice = activeFloorSlice();
    if (compass === null || !learned || !slice || trackedHeading(camMat) === null) return;
    state.xr.compassStart = false;
    state.xr.frame = M.alignFromPose(camMat, { x: slice.origin.x, y: slice.origin.y, z: slice.floorZ }, M.wrapAngle(compass + learned.turn), 1.50);
    state.xr.alignedCode = null;
    state.xr.alignedSlug = null;
    state.xr.roughCompass = true;
    state.xr.floorLocked = false;
    state.xr.drift = null;
    state.confirmedFloor = slice.floor;
    state.pendingFloor = null;
    setPhase('guiding');
    toast(t('alignedCompassMsg'));
}

/** After a QR line-up, the compass watches the tracked heading; a lasting gap means drift (told at most every 30 s). */
function watchCompassDrift(camMat, time) {
    if (state.xr.roughCompass || !state.xr.alignedCode) return;
    const compass = compassHeading();
    const tracked = trackedHeading(camMat);
    if (compass === null || tracked === null) return;
    state.xr.drift = M.watchDrift(state.xr.drift, tracked, compass, time);
    if (state.xr.drift.drifted && time - state.xr.driftWarnedAt > 30000) {
        state.xr.driftWarnedAt = time;
        state.xr.lastGuidingScanMs = 0;
        toast(t('driftMsg'));
    }
}

/** The first hit test of a frame, kept when it lies on a wall: it tells how far a code on that wall really is. */
function rememberWallHit(hits) {
    const pose = hits[0]?.getPose(state.xr.refSpace);
    const m = pose?.transform?.matrix;
    if (!m) return;
    const normal = [m[4], m[5], m[6]];
    if (Math.abs(normal[1]) < 0.35) {
        state.xr.wallHit = { point: [m[12], m[13], m[14]], normal, at: performance.now() };
    }
}

/** Tell once per code when its printed size differs from the map by more than a fifth. */
function reportCodeSize(code, sized) {
    const width = Number(code.qr?.width) || 0.18;
    if ((sized.source !== 'wall' && sized.source !== 'motion') || Math.abs(sized.scale - 1) <= 0.2 || state.xr.sizeWarned.has(code.slug)) return;
    state.xr.sizeWarned.add(code.slug);
    setTimeout(() => toast(t('qrSizeMsg', {
        code: code.checkpoint_code,
        measured: Math.round(sized.scale * width * 100),
        map: Math.round(width * 100),
    })), 3400);
}

function handleXrCodes(codes, snapshot) {
    if (!codes?.length) return false;
    // The QR-verified offer and a calibration under way keep the line-up they started from.
    if (state.phase === 'verified' || state.phase === 'calibrating') return false;
    let sawForeign = false;
    for (const item of codes) {
        const slug = M.slugFromCode(item.text);
        const code = slug ? state.codesBySlug.get(slug) : null;
        if (!code || !code.qr) {
            sawForeign = true;
            continue;
        }
        // While guiding, a code just lined up on is left alone for a while (no jitter while standing at it),
        // and the code the view was calibrated at by a wall touch is not used again: its facing is rougher.
        if (state.phase === 'guiding' && state.xr.alignedSlug === code.slug && performance.now() - state.xr.alignedAt < QR_REALIGN_MS) {
            continue;
        }
        if (state.phase === 'guiding' && state.wall.calibratedSlug === code.slug && state.xr.frame) {
            continue;
        }
        const fit = M.estimateCodePose(item.corners, snapshot.projection, snapshot.transform, code.qr.width || 0.18);
        if (!fit || fit.error > 0.045 || fit.distance < 0.2 || fit.distance > 4.5) continue;

        if (state.xr.sightingSlug !== code.slug) {
            state.xr.sightingSlug = code.slug;
            state.xr.sightings = [];
        }
        // The camera's place (tracked) and a recent hit test on the wall measure the code's real distance,
        // so a code printed at another size than the map says still lines up in the right place.
        const eye = [snapshot.transform[12], snapshot.transform[13], snapshot.transform[14]];
        const hit = state.xr.wallHit && performance.now() - state.xr.wallHit.at < 1500 ? state.xr.wallHit : null;
        state.xr.sightings.push({ centre: fit.centre, heading: fit.heading, eye, ambiguity: fit.ambiguity, distance: fit.distance, wallScale: hit ? M.scaleFromWall(eye, fit, hit) : null });
        if (state.xr.sightings.length > 3) state.xr.sightings.shift();

        const sized = M.chooseScale(state.xr.sightings, state.xr.codeScales.get(code.slug) ?? null);
        const avg = M.averagePose(M.rescaleSightings(state.xr.sightings, sized.scale));
        // Two or three sightings, always agreeing within 10°: three that disagree are not averaged into a
        // facing (the oldest drops out and the next sighting is waited for).
        const enough = state.xr.sightings.length >= 2 && avg.spreadDeg < 10;
        if (!enough) {
            if (state.phase === 'aligning') {
                setPhase('aligning', {
                    hint: t('alignHoldStill', { code: code.checkpoint_code, count: state.xr.sightings.length }),
                });
            }
            return true;
        }

        // Physical alignment locked to surveyed QR checkpoint position & wall heading!
        const sightings = state.xr.sightings;
        state.xr.frame = M.alignAt(avg.centre, avg.heading, code.qr);
        state.xr.qrFix = {
            slug: code.slug,
            frame: state.xr.frame,
            centre: avg.centre,
            heading: avg.heading,
            eye: sightings.reduce((sum, s) => sum.map((value, i) => value + s.eye[i] / sightings.length), [0, 0, 0]),
            spreadDeg: avg.spreadDeg,
            ambiguity: Math.min(...sightings.map((s) => s.ambiguity ?? Infinity)),
            distance: sightings.reduce((sum, s) => sum + (s.distance || 0), 0) / sightings.length,
            at: performance.now(),
        };
        state.xr.headingSource = 'qr';
        state.wall.calibratedSlug = null;
        state.xr.alignedCode = code.checkpoint_code;
        state.xr.alignedSlug = code.slug;
        state.xr.alignedAt = performance.now();
        state.xr.floorLocked = false;
        state.xr.sightings = [];
        state.xr.roughCompass = false;
        state.xr.compassStart = false;
        state.xr.drift = null;
        if (sized.source === 'wall' || sized.source === 'motion') state.xr.codeScales.set(code.slug, sized);
        reportCodeSize(code, sized);
        const lookingAt = state.xr.lastCamMat ? trackedHeading(state.xr.lastCamMat) : null;
        if (lookingAt !== null) learnCompass(M.wrapAngle(lookingAt - state.xr.frame.angle));
        state.confirmedFloor = code.floor_code;
        state.pendingFloor = null;

        const place = `checkpoint:${code.slug}`;
        if (state.from !== place) {
            state.from = place;
            const select = $('from-select');
            if (select && [...select.options].some((o) => o.value === place)) select.value = place;
            loadRoute(place);
        }
        // The first line-up (and the one on a new floor) offers to connect to the wall; later ones guide on.
        const offer = state.phase === 'aligning' || state.phase === 'floor_change';
        setPhase(offer ? 'verified' : 'guiding');
        toast(t('alignedMsg', { code: code.checkpoint_code }));
        return true;
    }
    if (sawForeign && state.phase === 'aligning') {
        toast(t('qrNotOnMap'));
    }
    return false;
}

// ---- connecting the phone to the wall at a QR code (ISM-203) -----------------

/** A QR line-up older than this is not used for a wall calibration: tracking may have drifted since. */
const WALL_FIX_MAX_AGE_MS = 120000;
/** Brightness of the camera picture is read this often while calibrating (ms). */
const WALL_LUMA_MS = 100;

/**
 * What a wall calibration starts from. Live tracking: the last QR line-up in the WebXR frame (code centre,
 * the code's facing, where the camera was). Camera mode: the code last lined up on, with the wall's facing
 * in the gyroscope's frame as that line-up put it. Null when there is nothing recent to calibrate.
 */
function currentWallFix(mode) {
    if (mode === 'xr') {
        const fix = state.xr.qrFix;
        const code = fix ? state.codesBySlug.get(fix.slug) : null;
        if (!fix || !code?.qr || !state.xr.frame || performance.now() - fix.at > WALL_FIX_MAX_AGE_MS) return null;
        return {
            slug: code.slug,
            code: code.checkpoint_code,
            label: code.label || code.checkpoint_code,
            floor: code.floor_code,
            qr: code.qr,
            frame: fix.frame,
            heading: fix.heading,
            centre: fix.centre,
            eye: fix.eye,
        };
    }
    const code = state.qrAligned ? state.codesBySlug.get(state.qrAligned.slug) : null;
    if (!code?.qr || state.sensor.mallOffset === null || !state.sensor.relativeSeen) return null;
    return {
        slug: code.slug,
        code: code.checkpoint_code,
        label: code.label || code.checkpoint_code,
        floor: code.floor_code,
        qr: code.qr,
        heading: M.wrapAngle((Number(code.qr.yaw) || 0) * M.DEG - state.sensor.mallOffset),
    };
}

/** Whether a wall calibration can start now (a recent QR line-up and its sensors). */
function canCalibrate() {
    if (state.wall.calibration) return false;
    if (state.xr.session) return Boolean(state.xr.qrFix && state.xr.frame);
    return state.cameraActive && Boolean(currentWallFix('camera'));
}

/** The text of a calibration message (the keys wall_<message>). */
function wallMessage(key, details = {}) {
    const deg = Number.isFinite(details?.linkChangeDeg) ? details.linkChangeDeg.toFixed(1) : '';
    return t(`wall_${key}`, { code: state.wall.fix?.code || 'QR', deg });
}

/** Shows the QR-verified offer, the calibration under way, or its failure (phases verified and calibrating). */
function renderWallPanel() {
    const panel = $('wall-panel');
    if (!panel) return;
    const phase = state.phase;
    const shown = phase === 'verified' || phase === 'calibrating';
    panel.hidden = !shown;
    if (!shown) return;

    const fix = state.wall.fix || currentWallFix(state.xr.session ? 'xr' : 'camera');
    const code = fix?.code || 'QR';
    const running = Boolean(state.wall.calibration);
    const failure = !running && phase === 'calibrating' ? state.wall.failure : null;
    const status = running ? state.wall.status : null;
    const set = (id, text) => {
        const element = $(id);
        if (element) element.textContent = text;
    };
    const show = (id, visible) => {
        const element = $(id);
        if (element) element.hidden = !visible;
    };

    panel.classList.toggle('is-warn', Boolean(failure));
    if (failure) {
        set('wall-eyebrow', t('wallEyebrow', { code }));
        set('wall-title', t('wallFailedTitle'));
        set('wall-hint', t('wallFailedHint'));
        set('wall-status', wallMessage(failure.reason, failure));
    } else if (running) {
        set('wall-eyebrow', t('wallEyebrow', { code }));
        set('wall-title', t('wallTitle'));
        set('wall-hint', t('wallOffer'));
        set('wall-status', wallMessage(status?.message || 'waiting', status?.details));
    } else {
        set('wall-eyebrow', t('verifiedEyebrow'));
        set('wall-title', fix ? t('verifiedTitle', { floor: floorName(fix.floor), place: fix.label }) : '');
        set('wall-hint', t('wallOffer'));
        set('wall-status', '');
    }
    show('wall-progress', running);
    const fill = $('wall-progress-fill');
    if (fill) fill.style.width = `${Math.round((status?.progress || 0) * 100)}%`;
    show('wall-connect-btn', phase === 'verified');
    show('wall-retry-btn', Boolean(failure));
    show('wall-skip-btn', !running);
    show('wall-cancel-btn', running);
}

/** Connect to Wall (and Try again, and Recalibrate): starts a calibration at the last QR code. */
function startWallCalibration() {
    const mode = state.xr.session ? 'xr' : 'camera';
    const fix = currentWallFix(mode);
    if (!fix) {
        // Nothing recent to calibrate against: scan a QR code first.
        state.wall.fix = null;
        state.wall.calibration = null;
        if (state.xr.session) {
            state.xr.alignedSlug = null;
            setPhase('aligning', { hint: t('wallNeedQr') });
        } else {
            setPhase('guiding');
        }
        toast(t('wallNeedQr'));
        return false;
    }
    if (state.phase !== 'calibrating') state.wall.returnTo = state.phase === 'verified' ? 'verified' : 'guiding';
    state.wall.fix = fix;
    state.wall.mode = mode;
    state.wall.failure = null;
    state.wall.resetPending = false;
    state.wall.luma = null;
    state.wall.lumaAt = 0;
    state.wall.calibration = new WallCalibration({ fix, mode, now: performance.now() });
    state.wall.status = state.wall.calibration.status;
    clearXrDomBillboards();
    setPhase('calibrating');
    return true;
}

/** Cancel: stops the calibration and goes back to where it started (the offer, or guiding). */
function cancelWallCalibration() {
    state.wall.calibration?.cancel();
    state.wall.calibration = null;
    state.wall.status = null;
    state.wall.failure = null;
    setPhase(state.wall.returnTo === 'verified' && currentWallFix(state.wall.mode || 'xr') ? 'verified' : 'guiding');
}

/** Continue without calibration: guides with the QR code's own line-up (or the last calibrated one). */
function continueWithoutCalibration() {
    state.wall.calibration?.cancel();
    state.wall.calibration = null;
    state.wall.status = null;
    state.wall.failure = null;
    if (state.xr.session && !state.xr.headingSource) state.xr.headingSource = 'qr';
    setPhase('guiding');
}

/**
 * Feeds one sample to the calibration under way and acts on its status: a success replaces the line-up,
 * a failure is shown with its reason (Try again or Continue without calibration).
 */
function wallStep(sample) {
    const calibration = state.wall.calibration;
    if (!calibration) return null;
    const status = calibration.update(sample);
    state.wall.status = status;
    if (status.stage === 'success') {
        applyWallResult(calibration.result);
    } else if (status.stage === 'failed') {
        failWallCalibration(calibration.failure);
    } else {
        renderWallPanel();
    }
    return status;
}

function failWallCalibration(failure) {
    state.wall.calibration = null;
    state.wall.failure = failure;
    if (failure?.reason === 'reset' || (state.xr.session && !state.xr.frame)) {
        // The tracking frame was reset: the QR line-up no longer holds, so scan a QR code again.
        state.wall.fix = null;
        setPhase('aligning', { hint: t('trackingReset') });
        toast(wallMessage('reset'));
        return;
    }
    setPhase('calibrating');
    renderWallDebug(performance.now(), null, true);
}

/** A successful calibration: the touched wall's facing replaces the QR code's (live tracking: the whole line-up). */
function applyWallResult(result) {
    const fix = state.wall.fix;
    state.wall.calibration = null;
    state.wall.failure = null;
    let correction = null;
    if (state.wall.mode === 'xr') {
        state.xr.frame = result.alignment;
        state.xr.floorLocked = false;
        state.xr.headingSource = 'wall';
        state.xr.alignedSlug = fix.slug;
        state.xr.alignedAt = performance.now();
        state.xr.drift = null;
        state.wall.calibratedSlug = fix.slug;
        correction = result.headingCorrectionDeg;
        const lookingAt = state.xr.lastCamMat ? trackedHeading(state.xr.lastCamMat) : null;
        if (lookingAt !== null) learnCompass(M.wrapAngle(lookingAt - state.xr.frame.angle));
    } else {
        const before = state.sensor.mallOffset;
        state.sensor.mallOffset = M.wrapAngle((Number(fix.qr.yaw) || 0) * M.DEG - result.wallHeading);
        correction = before === null ? null : M.wrapAngle(state.sensor.mallOffset - before) / M.DEG;
        state.wall.calibratedSlug = fix.slug;
        if (state.sensor.smoothBasis) learnCompass(M.wrapAngle(state.sensor.smoothBasis.yaw + state.sensor.mallOffset));
    }
    state.wall.result = { ...result, headingCorrectionDeg: correction, mode: state.wall.mode, slug: fix.slug };
    state.confirmedFloor = fix.floor;
    state.pendingFloor = null;
    setPhase('guiding');
    toast(Number.isFinite(correction)
        ? t('wallSuccessDetail', { deg: Math.abs(correction).toFixed(1) })
        : t('wallSuccess'));
    renderWallDebug(performance.now(), null, true);
}

/** The phone's motion and orientation readings for a calibration sample, each only while fresh. */
function wallSensorReadings(now) {
    const sensor = state.sensor;
    const motionFresh = sensor.motionAt > 0 && now - sensor.motionAt < 500;
    const basisFresh = sensor.gyroAt > 0 && now - sensor.gyroAt < 1500;
    return {
        gravity: motionFresh ? sensor.gravity : null,
        rotation: motionFresh ? sensor.rotation : null,
        accel: motionFresh ? sensor.accel : null,
        yawTotal: motionFresh ? sensor.yawTotal : null,
        basis: basisFresh ? sensor.gyroBasis : null,
    };
}

/** Live tracking: one calibration sample per XR frame, with or without a pose. */
function feedXrWall(xrFrame, camMat, now) {
    if (!state.wall.calibration || state.wall.mode !== 'xr') return;
    let luma = null;
    if (camMat && state.xr.scanner?.luminance && now - state.wall.lumaAt >= WALL_LUMA_MS) {
        state.wall.lumaAt = now;
        luma = state.xr.scanner.luminance(xrFrame, state.xr.refSpace);
        if (luma) state.wall.luma = { ...luma, at: now };
    }
    const hit = state.xr.wallHit && now - state.xr.wallHit.at < 1500 ? state.xr.wallHit : null;
    const reset = state.wall.resetPending;
    state.wall.resetPending = false;
    wallStep({ time: now, pose: camMat, luma, wallHit: hit, reset, ...wallSensorReadings(now) });
}

/** The brightness of the camera picture (camera mode), read at 32 × 24 pixels. */
function videoLuma() {
    const video = $('camera');
    if (!video || video.readyState < 2 || !video.videoWidth) return null;
    state.wall.lumaCanvas ??= Object.assign(document.createElement('canvas'), { width: 32, height: 24 });
    const context = state.wall.lumaCanvas.getContext('2d', { willReadFrequently: true });
    try {
        context.drawImage(video, 0, 0, 32, 24);
        return M.lumaStats(context.getImageData(0, 0, 32, 24).data, 32, 24);
    } catch {
        return null;
    }
}

/** Camera mode: one calibration sample per animation frame. */
function feedCameraWall(now) {
    if (!state.wall.calibration || state.wall.mode !== 'camera') return;
    let luma = null;
    if (now - state.wall.lumaAt >= WALL_LUMA_MS) {
        state.wall.lumaAt = now;
        luma = videoLuma();
        if (luma) state.wall.luma = { ...luma, at: now };
    }
    wallStep({ time: now, pose: null, luma, ...wallSensorReadings(now) });
}

/**
 * The tracking frame was reset (XRReferenceSpace "reset"): every WebXR position from before means
 * something else now, so the line-up, the QR line-up and any calibration under way are dropped rather
 * than carried over, and the visitor scans a QR code again.
 */
function handleTrackingReset() {
    state.xr.resetAt = performance.now();
    state.xr.frame = null;
    state.xr.qrFix = null;
    state.xr.alignedCode = null;
    state.xr.alignedSlug = null;
    state.xr.sightings = [];
    state.xr.floorLocked = false;
    state.xr.drift = null;
    state.xr.wallHit = null;
    state.xr.roughCompass = false;
    state.xr.compassStart = false;
    state.xr.headingSource = null;
    state.xr.liveMallPos = null;
    state.xr.liveYaw = null;
    state.wall.calibratedSlug = null;
    clearXrDomBillboards();
    if (state.wall.calibration) {
        // The calibration fails with the reason on its next sample.
        state.wall.resetPending = true;
        return;
    }
    state.wall.fix = null;
    setPhase('aligning', { hint: t('trackingReset') });
    toast(t('trackingReset'));
}

/** Whether the hidden diagnostics panel is on: #debug in the address, or localStorage ism-ar-debug = 1. */
function wallDebugEnabled() {
    if (/(^|[#&])debug\b/.test(location.hash)) return true;
    try {
        return localStorage.getItem('ism-ar-debug') === '1';
    } catch {
        return false;
    }
}

/** The hidden diagnostics panel: what the line-up and the calibration are based on, at most 4 times a second. */
function renderWallDebug(now, poseGood = null, force = false) {
    const panel = $('ar-debug');
    if (!panel || !state.wall.debug || (!force && now - state.wall.debugAt < 250)) return;
    state.wall.debugAt = now;
    panel.hidden = false;
    const sensor = state.sensor;
    const round = (value, digits = 1) => (typeof value === 'number' && Number.isFinite(value) ? value.toFixed(digits) : '–');
    const degrees = (radians) => (typeof radians === 'number' ? radians / M.DEG : null);
    const tilt = M.tiltFromGravity(sensor.gravity);
    const back = M.backTiltDeg(sensor.gravity);
    const speed = sensor.rotation ? Math.hypot(sensor.rotation.alpha, sensor.rotation.beta, sensor.rotation.gamma) : null;
    const accel = sensor.accel ? Math.hypot(...sensor.accel) : null;
    const fix = state.xr.qrFix;
    const status = state.wall.status;
    const result = state.wall.result;
    const position = state.xr.session ? state.xr.liveMallPos : null;
    const facing = state.xr.session
        ? state.xr.liveYaw
        : sensor.smoothBasis && sensor.mallOffset !== null ? M.wrapAngle(sensor.smoothBasis.yaw + sensor.mallOffset) : null;
    const lines = [
        `map position ${position ? `x ${round(position.x, 2)} y ${round(position.y, 2)} m` : '–'} · facing ${round(degrees(facing))}° (map yaw)`,
        `phase ${state.phase} · ${state.xr.session ? 'live tracking' : 'camera mode'} · heading from ${state.xr.headingSource || (state.wall.calibratedSlug ? 'wall' : 'qr')}`,
        `tracking ${poseGood === null ? '–' : poseGood ? 'good' : 'lost'} · last good ${state.xr.lastGoodPoseMs ? Math.round(now - state.xr.lastGoodPoseMs) : '–'} ms · reset ${state.xr.resetAt ? Math.round((now - state.xr.resetAt) / 1000) + ' s ago' : 'never'}`,
        `QR ${fix ? `${state.codesBySlug.get(fix.slug)?.checkpoint_code || fix.slug} facing ${round(degrees(fix.heading))}° spread ${round(fix.spreadDeg)}° ambiguity ${round(fix.ambiguity, 2)} at ${round(fix.distance, 2)} m` : '–'}`,
        `tilt pitch ${round(tilt?.pitchDeg)}° roll ${round(tilt?.rollDeg)}° · back ${round(back)}° · turning ${round(speed)}°/s · accel ${round(accel, 2)} m/s²`,
        `gyro yaw ${round(degrees(M.basisHeading(sensor.gyroBasis)))}° · added ${round(degrees(sensor.yawTotal))}° · luma ${round(state.wall.luma?.mean, 3)} dark ${round(state.wall.luma?.darkShare, 2)}`,
        `calibration ${state.wall.calibration ? `${status?.stage} · ${status?.message} · ${(status?.reasons || []).join(', ')}` : state.wall.failure ? `failed: ${state.wall.failure.reason}` : '–'}`,
        `last result ${result ? `${result.mode} at ${result.slug}: corrected ${round(result.headingCorrectionDeg)}° · moved ${round((result.shiftM ?? NaN) * 100)} cm · plane ${result.planeSource || '–'} · link change ${round(result.linkChangeDeg)}° · spread ${round(result.spreadDeg, 2)}° · ${result.headingSource}` : '–'}`,
    ];
    panel.textContent = lines.join('\n');
}

function quickAlignCorridor() {
    const slice = activeFloorSlice();
    if (state.xr.session && state.xr.lastCamMat && slice) {
        state.xr.frame = M.alignFromPose(
            state.xr.lastCamMat,
            { x: slice.origin.x, y: slice.origin.y, z: slice.floorZ },
            slice.heading,
            1.50
        );
        state.xr.alignedCode = null;
        state.xr.floorLocked = false;
        state.xr.roughCompass = false;
        state.xr.compassStart = false;
        state.xr.drift = null;
        state.confirmedFloor = slice.floor;
        state.pendingFloor = null;
        setPhase('guiding');
        toast(t('alignedCorridorMsg'));
        return;
    }
    if (slice && state.sensor.smoothBasis) {
        state.sensor.mallOffset = M.wrapAngle(slice.heading - state.sensor.smoothBasis.yaw);
    }
    if (slice) state.confirmedFloor = slice.floor;
    state.pendingFloor = null;
    setPhase('guiding');
    toast(t('alignedCorridorMsg'));
}

function confirmFloorTransition() {
    const targetFloor = state.pendingFloor;
    state.xr.frame = null;
    state.xr.qrFix = null;
    state.xr.headingSource = null;
    state.wall.calibratedSlug = null;
    state.xr.alignedCode = null;
    state.xr.sightings = [];
    state.xr.floorLocked = false;
    state.xr.roughCompass = false;
    state.xr.drift = null;
    state.xr.compassStart = true;
    if (targetFloor) {
        state.confirmedFloor = targetFloor;
        const nextIdx = state.steps.findIndex((s, i) => i > state.stepIndex && s.floor_code === targetFloor);
        if (nextIdx >= 0) {
            state.stepIndex = nextIdx;
            renderStep();
        }
    }
    setPhase('aligning');
}

async function startXrSession() {
    if (!navigator.xr) return;
    if (state.xr.session) {
        await stopXrSession();
        return;
    }
    setPhase('starting');
    try {
        stopCamera(); // Release getUserMedia synchronously before ARCore takes camera
        const overlayRoot = $('xr-overlay') || document.body;
        const session = await navigator.xr.requestSession('immersive-ar', {
            requiredFeatures: ['local-floor'],
            optionalFeatures: ['hit-test', 'dom-overlay', 'camera-access'],
            domOverlay: { root: overlayRoot },
        });
        const glCanvas = $('xr-webgl');
        const gl = glCanvas.getContext('webgl2', { xrCompatible: true, alpha: true, antialias: true })
            || glCanvas.getContext('webgl', { xrCompatible: true, alpha: true, antialias: true });
        await gl.makeXRCompatible?.();
        await session.updateRenderState({ baseLayer: new XRWebGLLayer(session, gl, { alpha: true }) });

        const renderer = new XrSceneRenderer(gl);
        const refSpace = await session.requestReferenceSpace('local-floor');
        let hitSource = null;
        try {
            const viewerSpace = await session.requestReferenceSpace('viewer');
            hitSource = await session.requestHitTestSource?.({ space: viewerSpace });
        } catch {
            hitSource = null;
        }

        let scanner = null;
        try {
            if (await CodeScanner.supported()) {
                const glHost = { getContext: () => gl, getRenderTarget: () => null, resetState: () => {}, setRenderTarget: () => {} };
                scanner = new CodeScanner(glHost, session, handleXrCodes);
            }
        } catch {
            scanner = null;
        }

        state.xr.session = session;
        state.xr.refSpace = refSpace;
        state.xr.hitSource = hitSource;
        state.xr.renderer = renderer;
        state.xr.scanner = scanner;
        state.xr.sightings = [];
        state.xr.sightingSlug = null;
        state.xr.lastCamMat = null;
        state.xr.lastGoodPoseMs = performance.now();
        state.xr.frame = null;
        state.xr.alignedCode = null;
        state.xr.floorLocked = false;
        state.xr.liveMallPos = null;
        state.xr.liveYaw = null;
        state.xr.startedAt = performance.now();
        state.xr.wallHit = null;
        state.xr.compassStart = true;
        state.xr.roughCompass = false;
        state.xr.drift = null;
        state.xr.qrFix = null;
        state.xr.headingSource = null;
        state.wall.calibration = null;
        state.wall.failure = null;
        state.wall.fix = null;
        state.wall.calibratedSlug = null;
        state.wall.resetPending = false;
        // A reset tracking frame (lost and found again elsewhere) invalidates every WebXR position kept.
        refSpace.addEventListener?.('reset', handleTrackingReset);
        clearXrDomBillboards();
        document.documentElement.classList.add('is-xr');
        document.body.classList.add('is-xr');

        const btn = $('xr-btn');
        if (btn) {
            btn.classList.add('is-live');
            btn.textContent = t('xrLive');
        }
        $('camera-prompt').hidden = true;
        // Require explicit physical alignment at a checkpoint (or quick align if map has 0 QRs)
        setPhase('aligning');

        session.addEventListener('end', () => {
            try { state.xr.scanner?.dispose(); } catch {}
            try { state.xr.renderer?.dispose(); } catch {}
            state.xr.session = null;
            state.xr.refSpace = null;
            state.xr.hitSource = null;
            state.xr.renderer = null;
            state.xr.scanner = null;
            state.xr.sightings = [];
            state.xr.lastCamMat = null;
            state.xr.frame = null;
            state.xr.qrFix = null;
            state.xr.headingSource = null;
            state.xr.alignedCode = null;
            state.xr.liveMallPos = null;
            state.xr.liveYaw = null;
            state.wall.calibration?.cancel();
            state.wall.calibration = null;
            state.wall.failure = null;
            state.wall.fix = null;
            state.wall.calibratedSlug = null;
            clearXrDomBillboards();
            document.documentElement.classList.remove('is-xr');
            document.body.classList.remove('is-xr');
            if (btn) {
                btn.classList.remove('is-live');
                btn.textContent = t('enableXr');
            }
            if (!PREVIEW && !document.hidden) {
                setPhase('starting');
                startCamera();
            }
        });

        const onXrFrame = (time, xrFrame) => {
            if (!state.xr.session) return;
            session.requestAnimationFrame(onXrFrame);

            const layer = session.renderState.baseLayer;
            gl.bindFramebuffer(gl.FRAMEBUFFER, layer.framebuffer);
            gl.viewport(0, 0, layer.framebufferWidth, layer.framebufferHeight);
            gl.clearColor(0, 0, 0, 0);
            gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);

            const pose = xrFrame.getViewerPose(refSpace);
            const hasGoodPose = Boolean(pose?.views?.length && pose.emulatedPosition !== true);

            // Detect tracking loss / camera covered -> pause overlays while preserving destination!
            // (A wall calibration covers the camera on purpose: it gets its sample without a pose.)
            if (!hasGoodPose) {
                feedXrWall(xrFrame, null, performance.now());
                renderWallDebug(performance.now(), false);
                if (state.phase === 'guiding' && time - state.xr.lastGoodPoseMs > 1200) {
                    clearXrDomBillboards();
                    setPhase('lost');
                }
                return;
            }
            state.xr.lastGoodPoseMs = time;
            const view = pose.views[0];
            const camMat = view.transform.matrix;
            state.xr.lastCamMat = Float64Array.from(camMat);

            let hits = [];
            if (state.xr.hitSource) {
                try {
                    hits = xrFrame.getHitTestResults(state.xr.hitSource);
                    rememberWallHit(hits);
                } catch {
                    hits = [];
                }
            }

            if (state.wall.calibration) {
                feedXrWall(xrFrame, state.xr.lastCamMat, performance.now());
                gl.bindFramebuffer(gl.FRAMEBUFFER, layer.framebuffer);
                gl.viewport(0, 0, layer.framebufferWidth, layer.framebufferHeight);
            }
            renderWallDebug(performance.now(), true);

            // Look for QR codes while aligning, on floor transitions, and about once a second while guiding,
            // so walking past any QR code of the map lines the view up with it again.
            const guidingScan = state.phase === 'guiding' && time - state.xr.lastGuidingScanMs >= GUIDING_SCAN_MS;
            if (state.xr.scanner && (state.phase === 'aligning' || state.phase === 'floor_change' || guidingScan)) {
                if (guidingScan) state.xr.lastGuidingScanMs = time;
                state.xr.scanner.capture(xrFrame, refSpace, time);
                gl.bindFramebuffer(gl.FRAMEBUFFER, layer.framebuffer);
                gl.viewport(0, 0, layer.framebufferWidth, layer.framebufferHeight);
            }

            // Before any QR code, a compass turn learned at earlier QR codes lines the view up roughly.
            if (state.phase === 'aligning' && !state.xr.frame && state.xr.compassStart && performance.now() - state.xr.startedAt > 1000) {
                tryCompassStart(camMat);
            }

            // Do not draw 3D route/signs until alignment succeeded (or while paused/lost/floor-changing, or
            // while the QR-verified offer or a wall calibration is on screen)
            if (!state.xr.frame || ['aligning', 'lost', 'floor_change', 'verified', 'calibrating'].includes(state.phase)) {
                clearXrDomBillboards();
                return;
            }

            // Silently snap floor height when ARCore detects the real floor plane
            if (state.xr.hitSource && !state.xr.floorLocked) {
                try {
                    if (hits.length) {
                        const hitPose = hits[0].getPose(refSpace);
                        const hitY = hitPose?.transform?.position?.y;
                        // Only a level surface is the floor: a hit on a wall must not set the floor height.
                        const hitUp = hitPose?.transform?.matrix?.[5];
                        const eyeY = camMat[13];
                        if (typeof hitY === 'number' && typeof hitUp === 'number' && hitUp > 0.9 && hitY < eyeY - 0.6 && hitY > eyeY - 2.3) {
                            const floorZ = activeFloorSlice()?.floorZ ?? 0;
                            state.xr.frame = M.onFloor(state.xr.frame, hitY, floorZ);
                            state.xr.floorLocked = true;
                        }
                    }
                } catch {}
            }

            const eye = [camMat[12], camMat[13], camMat[14]];
            const fwd = [-camMat[8], 0, -camMat[10]];
            state.xr.liveMallPos = M.toMall(state.xr.frame, eye);
            state.xr.liveYaw = Math.hypot(fwd[0], fwd[2]) > 1e-4
                ? M.wrapAngle(M.headingOf(fwd) - state.xr.frame.angle)
                : null;
            updateLiveNavigationFromMallPos(state.xr.liveMallPos);
            watchCompassDrift(camMat, performance.now());

            const slice = activeFloorSlice();
            if (!slice) return;

            const turnCue = $('turn-cue');
            const isOffRoute = slice.offRouteDist > 1.75;
            if (turnCue) {
                const liveYaw = state.xr.liveYaw ?? slice.heading;
                const yawErr = M.wrapAngle(slice.heading - liveYaw);
                if (isOffRoute) {
                    turnCue.textContent = slice.offRouteSide >= 0
                        ? t('offRouteRight', { metres: Math.max(1, Math.round(slice.offRouteDist)) })
                        : t('offRouteLeft', { metres: Math.max(1, Math.round(slice.offRouteDist)) });
                    turnCue.classList.add('is-warn');
                    turnCue.hidden = false;
                } else if (Math.abs(yawErr) > 0.85) {
                    turnCue.textContent = Math.abs(yawErr) > 2.35
                        ? t('turnAroundCue')
                        : yawErr > 0 ? t('turnLeftCue') : t('turnRightCue');
                    turnCue.classList.remove('is-warn');
                    turnCue.hidden = false;
                } else {
                    turnCue.hidden = true;
                    turnCue.classList.remove('is-warn');
                }
            }

            const { sampled, totalDist, visitorAlong } = buildSampledFloorPath(slice);
            const corridorPts = slice.fullFloorPts.length >= 2 ? slice.fullFloorPts : slice.forwardPts;
            const corridorAnns = M.filterCorridorAnnotations(state.annotations, {
                floor: slice.floor,
                origin: slice.origin,
                corridorPts,
                visitorAlong,
                destinationUnit: destinationUnitCode(),
                destinationName: state.destination,
                maxLateralM: 6.5,
                maxForwardM: 30,
            }).map((entry) => entry.ann);

            // Render 3D floor lane, rails, anchored forward-pulsing chevrons, static emerald destination beacon
            // & 3D annotation anchor stems directly in native 60fps GPU WebGL on XRWebGLLayer!
            state.xr.renderer?.render(view, {
                frame: state.xr.frame,
                floorZ: slice.floorZ,
                sampled,
                totalDist,
                visitorAlong,
                goalOnFloor: slice.goalOnFloor,
                annotations: corridorAnns,
                isOffRoute,
                offRouteSide: slice.offRouteSide,
                isConnector: slice.step.type === 'connector',
                isArrive: slice.step.type === 'arrive' || slice.step.type === 'stop',
                sec: time / 1000,
            });

            // Position native HTML AD / SHOP billboards & static goal chip (destination priority!)
            syncXrDomBillboards(view, slice, corridorAnns);

            if (time - state.sensor.lastMiniMapMs >= 80) {
                state.sensor.lastMiniMapMs = time;
                renderMiniMap(slice, state.xr.liveYaw ?? slice.heading);
            }
        };
        session.requestAnimationFrame(onXrFrame);
    } catch (error) {
        setPhase('failed', { reason: error?.message || error?.name || 'error' });
        toast(t('xrFailed', { reason: error?.message || error?.name || 'error' }));
        if (!PREVIEW && !document.hidden) startCamera();
    }
}

async function stopXrSession() {
    if (!state.xr.session) return;
    try { await state.xr.session.end(); } catch {}
}

// ---- Full 360-degree 3D orientation + walking stride sensor fallback -----------

function blendVec3(prev, next, alpha) {
    const dot = prev[0] * next[0] + prev[1] * next[1] + prev[2] * next[2];
    if (dot < 0.15) return next; // Never stall across antipodal / fast wide turns
    const x = prev[0] + (next[0] - prev[0]) * alpha;
    const y = prev[1] + (next[1] - prev[1]) * alpha;
    const z = prev[2] + (next[2] - prev[2]) * alpha;
    const len = Math.hypot(x, y, z) || 1;
    return [x / len, y / len, z / len];
}

/** A basis smoothed towards a new reading (low-pass, keeping crisp 1:1 turns). */
function blendBasis(previous, raw) {
    if (!previous) return raw;
    const right = blendVec3(previous.right, raw.right, 0.32);
    const up = blendVec3(previous.up, raw.up, 0.32);
    const forward = blendVec3(previous.forward, raw.forward, 0.32);
    return { right, up, forward, yaw: Math.atan2(forward[1], forward[0]) };
}

/**
 * Orientation readings. Chrome sends two kinds: compass readings (deviceorientationabsolute, with
 * north, but pulled tens of degrees by steel railings, reinforced concrete and magnets) and gyroscope
 * readings (deviceorientation, no north, not pulled, drifting only slowly). The view turns by the
 * gyroscope, lined up by a QR code or Align; the compass only gives the rough start, learns its turn
 * and watches for drift. A phone that sends only compass readings turns the view by them, as before.
 */
function handleOrientation(event) {
    if (typeof event.alpha !== 'number' || typeof event.beta !== 'number' || typeof event.gamma !== 'number') return;
    const screenAngle = Number(window.screen?.orientation?.angle ?? window.orientation ?? 0) || 0;
    const raw = M.deviceCameraBasis(event.alpha, event.beta, event.gamma, screenAngle);
    const isCompass = event.type === 'deviceorientationabsolute' || event.absolute === true;
    state.sensor.rawBasis = raw;
    state.sensor.active = true;

    if (isCompass) {
        state.sensor.absolute = true;
        state.sensor.lastAt = performance.now();
        state.sensor.trackedAtReading = state.xr.session && state.xr.lastCamMat ? trackedHeading(state.xr.lastCamMat) : null;
        state.sensor.compassBasis = blendBasis(state.sensor.compassBasis, raw);
        if (state.sensor.relativeSeen) return;
    } else {
        // Without the compass: what the wall touch bridges the covered camera with (unsmoothed).
        state.sensor.gyroBasis = raw;
        state.sensor.gyroAt = performance.now();
    }
    if (!isCompass && !state.sensor.relativeSeen) {
        state.sensor.relativeSeen = true;
        // From now on the view turns by the gyroscope: keep the mall heading it shows.
        if (state.sensor.smoothBasis && state.sensor.mallOffset !== null) {
            state.sensor.mallOffset = M.wrapAngle(state.sensor.mallOffset + state.sensor.smoothBasis.yaw - raw.yaw);
        }
        state.sensor.smoothBasis = null;
    }
    state.sensor.smoothBasis = blendBasis(state.sensor.smoothBasis, raw);
}

function bindOrientation() {
    if (typeof window === 'undefined' || !('DeviceOrientationEvent' in window)) return;
    window.addEventListener('deviceorientationabsolute', handleOrientation);
    window.addEventListener('deviceorientation', handleOrientation);
}

/**
 * Keeps the latest motion readings for the wall touch: gravity (accelerometer with gravity), acceleration,
 * the gyroscope's turning speeds, and the turning about the vertical added up (radians, counterclockwise
 * seen from above). A gap of more than 0.1 s between readings adds at most 0.1 s of turning.
 */
function recordMotion(event) {
    const sensor = state.sensor;
    const finite = (value) => typeof value === 'number' && Number.isFinite(value);
    const g = event.accelerationIncludingGravity;
    sensor.gravity = g && finite(g.x) && finite(g.y) && finite(g.z) ? [g.x, g.y, g.z] : null;
    const a = event.acceleration;
    sensor.accel = a && finite(a.x) && finite(a.y) && finite(a.z) ? [a.x, a.y, a.z] : null;
    const r = event.rotationRate;
    sensor.rotation = r && (finite(r.alpha) || finite(r.beta) || finite(r.gamma))
        ? { alpha: Number(r.alpha) || 0, beta: Number(r.beta) || 0, gamma: Number(r.gamma) || 0 }
        : null;
    const now = performance.now();
    const stamp = finite(event.timeStamp) && event.timeStamp > 0 ? event.timeStamp : now;
    const rate = sensor.rotation && sensor.gravity ? M.yawRate(sensor.rotation, sensor.gravity) : null;
    if (rate !== null) {
        const dt = sensor.motionStamp === null ? 0 : Math.min(0.1, Math.max(0, (stamp - sensor.motionStamp) / 1000));
        sensor.yawTotal = (sensor.yawTotal ?? 0) + rate * dt;
    }
    sensor.motionStamp = stamp;
    sensor.motionAt = now;
}

function bindMotion() {
    if (typeof window === 'undefined' || !('DeviceMotionEvent' in window)) return;
    window.addEventListener('devicemotion', (event) => {
        recordMotion(event);
        // In WebXR 6-DoF mode, ARCore tracks exact metres directly; stride detector is fallback
        if (state.xr.session || !state.cameraActive || !state.route?.path?.length) return;
        const acc = event.acceleration;
        const mag = acc && typeof acc.x === 'number'
            ? Math.hypot(acc.x || 0, acc.y || 0, acc.z || 0)
            : 0;
        const now = performance.now();
        if (mag > 2.2 && now - state.walk.lastStepMs > 460) {
            state.walk.lastStepMs = now;
            state.walk.offsetM += 0.72; // ~0.72 m average indoor walking stride
            const slice = activeFloorSlice();
            if (slice) updateLiveNavigationFromMallPos(slice.origin);
        }
    });
}

async function alignToRoute() {
    try {
        if (typeof DeviceOrientationEvent !== 'undefined' && typeof DeviceOrientationEvent.requestPermission === 'function') {
            await DeviceOrientationEvent.requestPermission();
        }
    } catch {}
    if (state.xr.session) {
        state.xr.frame = null;
        state.xr.alignedCode = null;
        state.xr.sightings = [];
        state.xr.floorLocked = false;
        state.xr.roughCompass = false;
        state.xr.compassStart = false;
        state.xr.drift = null;
        clearXrDomBillboards();
        setPhase('aligning');
        return;
    }
    const slice = activeFloorSlice();
    if (slice && state.sensor.smoothBasis) {
        state.sensor.mallOffset = M.wrapAngle(slice.heading - state.sensor.smoothBasis.yaw);
        renderArScene(performance.now());
    }
    toast(t('alignedCorridorMsg'));
}

// ---- start-point picker & route loading ----------------------------------------

function buildStartOptions() {
    const places = state.data?.places || {};
    const options = [];
    const seen = new Set();
    const push = (place, label, group) => {
        if (!place || place === config.to || seen.has(place)) return;
        seen.add(place);
        options.push({ place, label, group });
    };

    for (const item of places.checkpoints || []) {
        push(item.place, `${item.label || item.checkpoint_code} (${item.floor_code})`, 'checkpoints');
    }
    for (const item of places.end_points || []) {
        if ((item.kind || 'node') === 'node') {
            push(item.place, `${item.name} (${item.floor_code})`, 'points');
        }
    }
    for (const shop of places.shops || []) {
        const codes = shop.codes?.length ? ` (${shop.codes.join(', ')})` : '';
        push(shop.place, `${shop.name}${codes}`, 'shops');
    }
    for (const unit of places.units || []) {
        if (unit.shop_id) continue;
        const sign = state.data?.signs?.[unit.unit_code];
        push(unit.place, sign ? `${sign} (${unit.unit_code})` : `${t('shop')} ${unit.unit_code}`, 'shops');
    }
    for (const item of places.facilities || []) {
        push(item.place, `${item.name} (${item.floor_code})`, 'facilities');
    }
    if (options.length === 0) {
        const firstFloor = state.data?.floors?.[0]?.floor_code;
        for (const node of state.data?.nodes || []) {
            if (!firstFloor || node.floor === firstFloor) {
                push(`node:${node.code}`, state.data?.labels?.[node.code] ?? node.code, 'points');
            }
        }
    }
    return options;
}

function chooseInitialStart(options) {
    if (config.from && config.from !== config.to) {
        return config.from;
    }
    const places = state.data?.places || {};
    const firstCheckpoint = (places.checkpoints || []).find((c) => c.place !== config.to);
    if (firstCheckpoint) return firstCheckpoint.place;

    const firstFloor = state.data?.floors?.[0]?.floor_code;
    const entrancePoint = (places.end_points || []).find(
        (p) => (p.kind || 'node') === 'node' && p.place !== config.to && (!firstFloor || p.floor_code === firstFloor) && /main|entrance|lobby|gate/i.test(p.name)
    );
    if (entrancePoint) return entrancePoint.place;

    return options[0]?.place || '';
}

function fillFromSelect(options, selected) {
    const select = $('from-select');
    select.innerHTML = '';
    for (const item of options) {
        const option = document.createElement('option');
        option.value = item.place;
        option.textContent = item.label;
        select.appendChild(option);
    }
    if (selected && ![...select.options].some((o) => o.value === selected)) {
        const option = document.createElement('option');
        option.value = selected;
        option.textContent = placeLabel(selected);
        select.prepend(option);
    }
    if (selected) select.value = selected;
    $('from-bar').hidden = select.options.length === 0;
}

function renderStep() {
    const steps = state.steps;
    if (!steps.length) return;

    const index = Math.max(0, Math.min(state.stepIndex, steps.length - 1));
    state.stepIndex = index;
    state.walk.offsetM = 0;
    const step = steps[index];
    const next = steps[index + 1] ?? null;
    const iconKey = M.stepIcon(step);

    $('icon').textContent = ICONS[iconKey] ?? ICONS.ahead;
    const arrowBox = $('floating-arrow');
    arrowBox.classList.toggle('is-connector', step.type === 'connector');
    arrowBox.classList.toggle('is-arrive', step.type === 'arrive' || step.type === 'stop');

    const say = $('say');
    say.classList.remove('error');
    say.textContent = step.instruction;

    const floor = step.floor_code ? floorName(step.floor_code) : '';
    const dist = step.length_m > 0 ? `${Math.round(step.length_m)} m` : '';
    $('meta').textContent = dist
        ? t('stepMeta', { metres: dist, floor, current: index + 1, total: steps.length })
        : t('stepMetaNoDist', { floor, current: index + 1, total: steps.length });

    const preview = $('next-preview');
    if (next) {
        preview.textContent = t('nextPrefix', { instruction: next.instruction });
        preview.hidden = false;
    } else {
        preview.hidden = true;
    }

    $('step-count').textContent = `${index + 1}/${steps.length}`;
    $('progress-fill').style.width = `${Math.round(((index + 1) / steps.length) * 100)}%`;
    $('prev-step').disabled = index === 0;
    $('next-step').disabled = index >= steps.length - 1;
    $('toggle-steps').disabled = false;

    for (const btn of $('steps-list').querySelectorAll('button')) {
        btn.classList.toggle('active', Number(btn.dataset.index) === index);
    }

    renderArScene(performance.now());
    renderMiniMap();
    if (state.voiceEnabled) speakStep(step);
}

function speakStep(step) {
    if (!step || typeof window === 'undefined' || !('speechSynthesis' in window) || typeof SpeechSynthesisUtterance === 'undefined') return;
    try {
        window.speechSynthesis.cancel();
        const utter = new SpeechSynthesisUtterance(step.instruction);
        utter.lang = config.lang === 'bn' ? 'bn-BD' : 'en-US';
        utter.rate = 1.0;
        window.speechSynthesis.speak(utter);
    } catch {
        // Ignore browser autoplay / speech errors silently
    }
}

function toggleVoice() {
    if (typeof window === 'undefined' || !('speechSynthesis' in window)) {
        toast(t('voiceUnsupported'));
        return;
    }
    state.voiceEnabled = !state.voiceEnabled;
    const btn = $('voice-toggle');
    if (btn) {
        btn.classList.toggle('is-on', state.voiceEnabled);
        btn.setAttribute('aria-pressed', state.voiceEnabled ? 'true' : 'false');
        btn.textContent = state.voiceEnabled ? '🔊' : '🔇';
    }
    if (state.voiceEnabled) {
        toast(t('voiceOn'));
        speakStep(state.steps[state.stepIndex]);
    } else {
        try { window.speechSynthesis.cancel(); } catch {}
        toast(t('voiceOff'));
    }
}

function buildStepsList() {
    const list = $('steps-list');
    list.innerHTML = '';
    state.steps.forEach((step, index) => {
        const li = document.createElement('li');
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.dataset.index = String(index);

        const glyph = document.createElement('span');
        glyph.className = 'step-glyph';
        glyph.textContent = ICONS[M.stepIcon(step)] ?? ICONS.ahead;

        const body = document.createElement('span');
        body.className = 'step-body';
        const title = document.createElement('span');
        title.className = 'step-title';
        title.textContent = step.instruction;
        const sub = document.createElement('span');
        sub.className = 'step-sub';
        const parts = [];
        if (step.length_m > 0) parts.push(`${Math.round(step.length_m)} m`);
        if (step.floor_code) parts.push(floorName(step.floor_code));
        sub.textContent = parts.join(' · ');

        body.append(title, sub);
        btn.append(glyph, body);
        btn.addEventListener('click', () => {
            selectStep(index);
            $('steps-sheet').hidden = true;
        });
        li.appendChild(btn);
        list.appendChild(li);
    });
}

function selectStep(index) {
    if (!state.steps.length) return;
    state.stepIndex = Math.max(0, Math.min(index, state.steps.length - 1));
    renderStep();
}

function nextStep() {
    selectStep(state.stepIndex + 1);
}

function prevStep() {
    selectStep(state.stepIndex - 1);
}

function showRouteError(message) {
    state.route = null;
    state.lengths = null;
    state.starts = null;
    state.steps = [];
    $('icon').textContent = '!';
    $('floating-arrow').classList.remove('is-connector', 'is-arrive');
    const say = $('say');
    say.textContent = message;
    say.classList.add('error');
    $('meta').textContent = '';
    $('next-preview').hidden = true;
    $('trip').textContent = '';
    $('step-count').textContent = '';
    $('progress-fill').style.width = '0%';
    $('prev-step').disabled = true;
    $('next-step').disabled = true;
    $('toggle-steps').disabled = true;
    $('steps-list').innerHTML = '';
    $('minimap-wrap').hidden = true;
}

async function loadRoute(from) {
    state.from = from;
    if (!from) {
        showRouteError(t('noStartPoints'));
        return;
    }
    try {
        const route = await call(config.routeUrl, {
            from,
            to: [config.to],
            step_free: config.stepFree ? 1 : 0,
            cost: config.cost,
        });
        state.route = route;
        state.lengths = route.path?.length ? M.pathLengths(route.path) : [];
        state.starts = route.path?.length ? M.stepStarts(route, state.lengths) : [];
        state.autoStep = null;
        state.destination = route.to?.[route.to.length - 1]?.label ?? state.destination;
        $('destination').textContent = t('toPlace', { place: state.destination });
        const floors = (route.floors || []).map(floorName).join(' → ');
        $('trip').textContent = t('tripSummary', {
            metres: Math.round(route.total.length_m),
            minutes: Math.max(1, route.total.minutes),
            floors,
        });

        state.steps = Array.isArray(route.steps) ? route.steps : [];
        state.stepIndex = state.steps.length > 1 && state.steps[0].type === 'start' ? 1 : 0;
        buildStepsList();
        renderStep();
    } catch (error) {
        showRouteError(t('noRoute', { reason: error.message }));
    }
}

async function loadMapAndRoute() {
    if (!config.to) {
        showRouteError(t('noDestination'));
        $('hud').setAttribute('aria-busy', 'false');
        return;
    }
    try {
        state.data = await call(config.dataUrl);
        state.data.labels = state.data.labels || {};
        state.data.signs = state.data.signs || {};
        state.annotations = Array.isArray(state.data.annotations) ? state.data.annotations : [];
        (state.data.floors || []).forEach((floor) => state.floors.set(floor.floor_code, floor));
        (state.data.nodes || []).forEach((node) => state.nodes.set(node.code, node));
        (state.data.qr_codes || []).forEach((code) => state.codesBySlug.set(code.slug, code));
        state.destination = placeLabel(config.to);
        $('destination').textContent = t('toPlace', { place: state.destination });

        const options = buildStartOptions();
        const initialFrom = chooseInitialStart(options);
        fillFromSelect(options, initialFrom);
        await loadRoute(initialFrom);
        if (state.cameraActive) startQrWatch();
    } catch (error) {
        showRouteError(error.message);
    } finally {
        $('hud').setAttribute('aria-busy', 'false');
    }
}

function exitPage() {
    stopXrSession();
    stopCamera();
    try { window.speechSynthesis?.cancel(); } catch {}
    if (state.rafId !== null) {
        cancelAnimationFrame(state.rafId);
        state.rafId = null;
    }
    window.close();
    setTimeout(() => {
        if (window.history.length > 1) {
            window.history.back();
        } else {
            toast(t('closeTab'));
        }
    }, 250);
}

// ---- boot ----------------------------------------------------------------------

function boot() {
    translate();
    $('prev-step').disabled = true;
    $('next-step').disabled = true;
    $('toggle-steps').disabled = true;

    $('exit').addEventListener('click', exitPage);
    $('back-to-map')?.addEventListener('click', exitPage);
    $('done-ar-btn')?.addEventListener('click', exitPage);
    $('align-btn')?.addEventListener('click', alignToRoute);
    $('realign-btn')?.addEventListener('click', alignToRoute);
    $('wall-connect-btn')?.addEventListener('click', startWallCalibration);
    $('wall-retry-btn')?.addEventListener('click', startWallCalibration);
    $('recal-btn')?.addEventListener('click', startWallCalibration);
    $('wall-skip-btn')?.addEventListener('click', continueWithoutCalibration);
    $('wall-cancel-btn')?.addEventListener('click', cancelWallCalibration);
    state.wall.debug = wallDebugEnabled();
    window.addEventListener('hashchange', () => {
        state.wall.debug = wallDebugEnabled();
        if (!state.wall.debug && $('ar-debug')) $('ar-debug').hidden = true;
    });
    $('quick-align-btn')?.addEventListener('click', quickAlignCorridor);
    $('confirm-floor-btn')?.addEventListener('click', confirmFloorTransition);
    $('voice-toggle')?.addEventListener('click', toggleVoice);
    $('xr-btn')?.addEventListener('click', startXrSession);
    $('start-camera').addEventListener('click', startCamera);
    $('prev-step').addEventListener('click', prevStep);
    $('next-step').addEventListener('click', nextStep);
    $('toggle-steps').addEventListener('click', () => {
        $('steps-sheet').hidden = !$('steps-sheet').hidden;
    });
    $('close-steps').addEventListener('click', () => {
        $('steps-sheet').hidden = true;
    });
    $('from-select').addEventListener('change', () => {
        loadRoute($('from-select').value);
    });

    window.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowRight') nextStep();
        else if (event.key === 'ArrowLeft') prevStep();
    });
    window.addEventListener('resize', resizeArCanvas);
    window.addEventListener('pagehide', () => {
        stopXrSession();
        stopCamera();
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stopXrSession();
            stopCamera();
        } else if (!PREVIEW && !state.inAppBrowser && !state.xr.session && !state.cameraActive) {
            startCamera();
        }
    });

    bindOrientation();
    bindMotion();
    checkXrSupport();
    startArLoop();

    state.inAppBrowser = PREVIEW ? null : M.inAppBrowser(navigator.userAgent);
    if (PREVIEW) {
        toast(t('previewNote'));
    } else if (state.inAppBrowser) {
        showInAppBrowserNotice(state.inAppBrowser);
    } else {
        startCamera();
    }
    loadMapAndRoute();
}

window.ismAr = {
    state,
    nextStep,
    prevStep,
    selectStep,
    loadRoute,
    startCamera,
    stopCamera,
    startXrSession,
    stopXrSession,
    alignToRoute,
    setPhase,
    handleXrCodes,
    handleCameraCodes,
    startWallCalibration,
    cancelWallCalibration,
    continueWithoutCalibration,
    wallStep,
    currentWallFix,
    handleTrackingReset,
    recordMotion,
    quickAlignCorridor,
    confirmFloorTransition,
    tryCompassStart,
    watchCompassDrift,
    updateLiveNavigationFromMallPos,
    activeFloorSlice,
    maths: M,
};

boot();
