/**
 * Floor details in the 3D editor: after import names a scan's floors G, F1…
 * by their order, an administrator gives a floor its own code, name and
 * height. The map service checks everything again (FloorEditor); this module
 * only checks the form early and words what it does, so Node can test it.
 */

export const CODE_PATTERN = /^[A-Za-z0-9][A-Za-z0-9-]{0,19}$/;
export const MAX_NAME = 60;
export const MIN_ELEVATION = -100;
export const MAX_ELEVATION = 1000;

/** The floor as the Floor selector lists it: "F1 · First floor (3.27 m)". */
export function floorLabel(floor) {
    return `${floor.floor_code} · ${floor.name} (${floor.elevation_m} m)`;
}

/** A published map's floors keep their code and height: apps, routes and printed QR signs use them. */
export function isLocked(pkg) {
    return pkg?.map?.status === 'published';
}

/**
 * Checks the form against the map's floors.
 *
 * @param {{floor_code: string, name: string, elevation_m: string|number}} input what the form holds
 * @param {Array<{floor_code: string, name: string, elevation_m: number}>} floors the map's floors
 * @param {string} currentCode the floor being changed
 * @param {boolean} locked the map is published
 * @returns {{error: string|null, body: object|null, codeChanged: boolean, heightChanged: boolean, nameChanged: boolean}}
 */
export function checkFloor(input, floors, currentCode, locked) {
    const floor = floors.find((f) => f.floor_code === currentCode);
    const result = { error: null, body: null, codeChanged: false, heightChanged: false, nameChanged: false };
    if (!floor) {
        return { ...result, error: `This map has no floor ${currentCode}.` };
    }
    const code = String(input.floor_code ?? '').trim();
    const name = String(input.name ?? '').trim();
    const heightText = String(input.elevation_m ?? '').trim().replace(',', '.');
    const height = Number(heightText);

    if (!CODE_PATTERN.test(code)) {
        return { ...result, error: 'A floor code is 1 to 20 letters, digits or hyphens, starting with a letter or digit, such as B1, G or F1.' };
    }
    const taken = floors.find((f) => f.floor_code !== currentCode && f.floor_code.toLowerCase() === code.toLowerCase());
    if (taken) {
        return { ...result, error: `This map already has a floor ${taken.floor_code}.` };
    }
    if (name === '' || name.length > MAX_NAME) {
        return { ...result, error: `Give the floor a name of 1 to ${MAX_NAME} characters.` };
    }
    if (heightText === '' || !Number.isFinite(height) || height < MIN_ELEVATION || height > MAX_ELEVATION) {
        return { ...result, error: `The floor height is a number of metres between ${MIN_ELEVATION} and ${MAX_ELEVATION}.` };
    }

    const elevation = Math.round(height * 100) / 100;
    const codeChanged = code !== currentCode;
    const heightChanged = Math.abs(elevation - Number(floor.elevation_m)) >= 0.005;
    const nameChanged = name !== floor.name;
    if (locked && (codeChanged || heightChanged)) {
        return { ...result, codeChanged, heightChanged, nameChanged, error: 'This map is published, so only the floor’s name can change. Unpublish it on the Maps page to change its code or height.' };
    }
    if (!codeChanged && !heightChanged && !nameChanged) {
        return { ...result, error: 'Nothing to save: the code, name and height are as they are.' };
    }

    return { error: null, body: { floor_code: code, name, elevation_m: elevation }, codeChanged, heightChanged, nameChanged };
}

/**
 * What saving will do, shown under the form before the administrator saves.
 *
 * @param {{codeChanged: boolean, heightChanged: boolean}} check the result of checkFloor
 */
export function effectNote(check) {
    const notes = [];
    if (check.codeChanged) {
        notes.push('Points, paths, QR codes, lift stops and signs on this floor move to the new code. Facilities placed on it show as moved in the Smart Mall app until the app’s floor codes match this map’s again.');
    }
    if (check.heightChanged) {
        notes.push('Points, the navigation graph and QR codes on this floor move to the new height. The 3D model and the signs on its walls stay where they are.');
    }
    return notes.join(' ');
}
