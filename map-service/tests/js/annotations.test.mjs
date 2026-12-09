// Run with: node --test tests/js/   (from map-service; Node 20+, no packages)
import { test } from 'node:test';
import assert from 'node:assert/strict';
import * as A from '../../public/viewer/annotations.js';

const close = (actual, expected, tolerance = 1e-9) => assert.ok(Math.abs(actual - expected) <= tolerance, `${actual} is not close to ${expected}`);

test('mall and three.js coordinates convert both ways (three = x, z, -y)', () => {
    assert.deepEqual(A.mallToThree({ x: 1, y: 2, z: 3 }), [1, 3, -2]);
    assert.deepEqual(A.threeToMall([1, 3, -2]), { x: 1, y: 2, z: 3 });
    assert.deepEqual(A.threeToMall({ x: 4, y: 0.5, z: 6 }), { x: 4, y: -6, z: 0.5 });
});

test('a panel facing yaw points its +Z normal that way in three.js', () => {
    for (const yaw of [0, 45, 90, 180, 270, 333]) {
        const rotationY = A.yawToRotationY(yaw);
        const normal = [Math.sin(rotationY), 0, Math.cos(rotationY)];
        close(A.threeDirectionToYaw(normal), yaw, 1e-6);
    }
    close(A.threeDirectionToYaw([0, 0, -1]), 90);
    assert.equal(A.normaliseDegrees(-1e-15), 0);
    assert.equal(A.roundYaw(359.6), 0);
    assert.equal(A.roundYaw(-90), 270);
    close(A.threeDirectionToYaw([-1, 0, 0]), 180);
});

test('surfaces are walls when their normal is mostly horizontal', () => {
    assert.equal(A.mountForNormal([1, 0, 0]), 'wall');
    assert.equal(A.mountForNormal([0.7, 0.5, 0.5]), 'wall');
    assert.equal(A.mountForNormal([0, 1, 0]), 'floor');
    assert.equal(A.mountForNormal({ x: 0.2, y: 0.95, z: 0 }), 'floor');
});

test('new annotations get defaults per kind and mount, and the next free id', () => {
    const existing = [{ id: 'ann-0007' }, { id: 'other' }];
    const sign = A.createAnnotation('shop_sign', { x: 1.23456, y: 2, z: 1.5 }, { yaw_deg: -90, mount: 'wall', floor_code: 'G', existing, now: '2026-11-22T00:00:00Z' });
    assert.equal(sign.id, 'ann-0008');
    assert.equal(sign.width_m, 2.4);
    assert.equal(sign.lift_m, 0);
    assert.equal(sign.yaw_deg, 270);
    assert.equal(sign.position.x, 1.2346);
    assert.deepEqual(A.validateAnnotation(sign), []);
    close(A.panelHeight(sign), 0.6);

    const ad = A.createAnnotation('advertisement', { x: 0, y: 0, z: 0 }, { mount: 'floor' });
    assert.equal(ad.lift_m, 0.1);
    assert.equal(ad.subtitle, 'Your offer here');
    close(A.panelHeight(ad), 1.2);
    assert.equal(A.defaultLift('shop_sign', 'floor'), 2.2);
    assert.throws(() => A.createAnnotation('banner', { x: 0, y: 0, z: 0 }));
});

test('validation reports every broken field', () => {
    const bad = { ...A.createAnnotation('shop_sign', { x: 0, y: 0, z: 0 }), text: '', background: 'red', width_m: 50, yaw_deg: 360, mount: 'ceiling', lift_m: 20, unit_code: 'x'.repeat(41) };
    const errors = A.validateAnnotation(bad).join(' | ');
    for (const part of ['text', 'colours', 'width', 'yaw', 'mount', 'height', 'unit code']) {
        assert.match(errors, new RegExp(part));
    }
    assert.deepEqual(A.validateAnnotation(null), ['not an object']);
});

test('images are data URLs under 1 MB or links from the map service', () => {
    assert.ok(A.isImageReference('data:image/png;base64,AAAA'));
    assert.ok(A.isImageReference('http://127.0.0.1:8100/files/maps/x/images/a.jpg?signature=1'));
    assert.ok(A.isImageReference('/files/maps/x/images/a.jpg'));
    assert.ok(!A.isImageReference('data:image/gif;base64,AAAA'));
    assert.ok(!A.isImageReference('javascript:alert(1)'));
    assert.ok(!A.isImageReference(`data:image/png;base64,${'A'.repeat(1_600_000)}`));
});

test('serialise and parse round-trip; invalid entries are skipped and duplicate ids renumbered', () => {
    const a = A.createAnnotation('shop_sign', { x: 1, y: 2, z: 3 });
    const b = { ...A.createAnnotation('advertisement', { x: 4, y: 5, z: 6 }), id: a.id };
    const broken = { ...a, id: 'ann-0099', text: '' };
    const document = A.serialise([a, b, broken], { generated_at: '2026-11-22T09:29:52+00:00' });
    assert.equal(document.format, 'ism-map-annotations');
    assert.equal(document.package_generated_at, '2026-11-22T09:29:52+00:00');

    const result = A.parse(JSON.stringify(document));
    assert.equal(result.annotations.length, 2);
    assert.equal(result.annotations[0].id, 'ann-0001');
    assert.equal(result.annotations[1].id, 'ann-0002');
    assert.equal(result.errors.length, 1);
    assert.deepEqual(A.parse({ format: 'other' }).errors, ['not an ism-map-annotations file']);
    assert.deepEqual(A.parse({ format: 'ism-map-annotations', format_version: 9 }).errors, ['unsupported format_version 9']);
});

test('text wraps to the allowed number of lines', () => {
    const measure = (text) => text.length * 10;
    assert.deepEqual(A.wrapText('Cafe Aroma', 200, measure), ['Cafe Aroma']);
    assert.deepEqual(A.wrapText('Winter Sale fifty percent off', 120, measure), ['Winter Sale', 'fifty…']);
    assert.deepEqual(A.wrapText('Supercalifragilistic', 50, measure), ['Supercalifragilistic']);
});

test('panel text shrinks until every word fits rather than being cut short', () => {
    const measureAt = (text, size) => text.length * size * 0.5;
    const short = A.fitText('Cafe Brew', 880, 100, 2, measureAt);
    assert.deepEqual(short, { lines: ['Cafe Brew'], size: 100 });

    const advert = A.fitText('Fresh coffee from 8 am', 880, 245, 3, measureAt);
    assert.equal(advert.lines.join(' '), 'Fresh coffee from 8 am', 'no word is cut');
    assert.ok(advert.size < 245 && advert.size > 12);

    const sale = A.fitText('Winter Sale: up to 30% off', 880, 245, 3, measureAt);
    assert.equal(sale.lines.join(' '), 'Winter Sale: up to 30% off');
    assert.ok(sale.lines.every((line) => measureAt(line, sale.size) <= 880));

    const tooLong = A.fitText('word '.repeat(200).trim(), 100, 40, 2, measureAt);
    assert.ok(tooLong.size <= 12 / 0.92, 'it gives up at the smallest size');
    assert.equal(tooLong.lines.length, 2);
    assert.ok(tooLong.lines[1].endsWith('…'), 'only text that cannot fit is cut');
});

test('separate tab edits, deletions and renewed image links can be reconciled', () => {
    const first = A.createAnnotation('shop_sign', { x: 0, y: 0, z: 1 });
    first.image = '/files/maps/test/lobby.png?signature=old';
    const second = { ...first, id: 'ann-0002', text: 'Cafe' };
    const third = { ...first, id: 'ann-0003', text: 'Removed' };
    const base = [first, second, third];
    const local = [{ ...first, text: 'East lobby' }, second];
    const remote = [{ ...first, image: '/files/maps/test/lobby.png?signature=new' }, { ...second, text: 'New cafe' }, third];
    const result = A.mergeAnnotations(base, local, remote);
    assert.deepEqual(result.conflicts, []);
    assert.deepEqual(result.annotations.map((a) => a.text), ['East lobby', 'New cafe']);
});

test('a same-sign edit or deletion requires a choice and preserves independent edits', () => {
    const sign = A.createAnnotation('shop_sign', { x: 0, y: 0, z: 1 });
    const other = { ...sign, id: 'ann-0002', text: 'Another sign' };
    for (const local of [[{ ...sign, text: 'Local' }], []]) {
        const remote = [{ ...sign, text: 'Remote' }, other];
        const merge = (choice) => A.mergeAnnotations([sign], local, remote, choice);
        assert.deepEqual(merge().conflicts, [sign.id]);
        assert.deepEqual(merge('remote').annotations, remote);
        assert.deepEqual(merge('local').annotations, [...local, other]);
    }
});

test('leaving before save retains the revision and local edits for the same map', () => {
    class Storage {
        setItem(key, value) { this[key] = value; }
        getItem(key) { return this[key] ?? null; }
        removeItem(key) { delete this[key]; }
    }
    const storage = new Storage();
    const closing = new A.AnnotationDrafts(storage, 'mall-a', 'first-tab');
    const reopened = new A.AnnotationDrafts(storage, 'mall-a', 'second-tab');
    const baseline = { revision: 3, annotations: [] };
    closing.keep(baseline, [{ id: 'ann-0001', text: 'Pending' }]);
    const recovered = reopened.latest();
    assert.deepEqual(recovered.draft.baseline, baseline);
    assert.equal(recovered.draft.annotations[0].text, 'Pending');
    assert.deepEqual(new A.AnnotationDrafts(storage, 'mall-b', 'third-tab').otherKeys(), []);
    closing.keep(baseline, [{ id: 'ann-0001', text: 'A later edit' }]);
    reopened.saved(recovered);
    assert.equal(reopened.latest().draft.annotations[0].text, 'A later edit');
    reopened.saved(reopened.latest());
    assert.deepEqual(reopened.otherKeys(), []);
});

test('a panel centre is lifted on a wall and stands on its pole on the floor; node codes are checked', () => {
    const wall = A.createAnnotation('shop_sign', { x: 1, y: 2, z: 3.4 }, { mount: 'wall', floor_code: 'F1' });
    assert.equal(wall.node_code, null);
    wall.lift_m = 0.5;
    assert.deepEqual(A.panelCentre(wall), { x: 1, y: 2, z: 3.9 });
    const stand = A.createAnnotation('advertisement', { x: 0, y: 0, z: 0 }, { mount: 'floor', floor_code: 'G' });
    close(A.panelCentre(stand).z, stand.lift_m + A.panelHeight(stand) / 2);
    assert.deepEqual(A.validateAnnotation({ ...wall, node_code: 'E-F1-02' }), []);
    assert.equal(A.validateAnnotation({ ...wall, node_code: 'x'.repeat(81) }).length, 1);
});

test('the sign list filters by kind, floor and every word of the search', () => {
    const signs = [
        { id: 'ann-0001', kind: 'shop_sign', floor_code: 'G', unit_code: 'G-03', node_code: 'E-G-03', text: 'Bata', subtitle: '' },
        { id: 'ann-0002', kind: 'advertisement', floor_code: 'F1', unit_code: null, node_code: 'F1-N0017', text: 'Winter sale', subtitle: 'Bata shoes 30% off' },
        { id: 'ann-0003', kind: 'shop_sign', floor_code: 'F1', unit_code: 'F1-02', node_code: 'E-F1-02', text: 'Apple Gadgets', subtitle: '' },
    ];
    const ids = (list) => list.map((sign) => sign.id);
    assert.deepEqual(ids(A.filterSigns(signs)), ['ann-0001', 'ann-0002', 'ann-0003']);
    assert.deepEqual(ids(A.filterSigns(signs, { kind: 'shop_sign' })), ['ann-0001', 'ann-0003']);
    assert.deepEqual(ids(A.filterSigns(signs, { kind: 'advertisement' })), ['ann-0002']);
    assert.deepEqual(ids(A.filterSigns(signs, { floor: 'F1' })), ['ann-0002', 'ann-0003']);
    assert.deepEqual(ids(A.filterSigns(signs, { query: 'BATA' })), ['ann-0001', 'ann-0002']);
    assert.deepEqual(ids(A.filterSigns(signs, { query: 'bata  floor g' })), ['ann-0001']);
    assert.deepEqual(ids(A.filterSigns(signs, { query: 'e-f1-02' })), ['ann-0003']);
    assert.deepEqual(ids(A.filterSigns(signs, { query: 'advertisement' })), ['ann-0002']);
    assert.deepEqual(A.filterSigns(signs, { kind: 'advertisement', floor: 'G' }), []);
    assert.deepEqual(A.SIGN_FILTERS.map((filter) => filter.label), ['All', 'Shop signs', 'Advertisements', 'Hidden']);
});

test('the sign list keeps hidden signs under All and lists them alone under Hidden', () => {
    const signs = [
        { id: 'ann-0001', kind: 'shop_sign', text: 'Bata', floor_code: 'G' },
        { id: 'ann-0002', kind: 'advertisement', text: 'Winter sale', floor_code: 'G', hidden: true },
        { id: 'ann-0003', kind: 'shop_sign', text: 'Night market', floor_code: '1', schedule: { type: 'daily', opens: '18:00', closes: '23:00' } },
    ];
    const ids = (list) => list.map((annotation) => annotation.id);
    assert.deepEqual(ids(A.filterSigns(signs)), ['ann-0001', 'ann-0002', 'ann-0003'], 'All shows every one, hidden ones included');
    assert.deepEqual(ids(A.filterSigns(signs, { kind: 'hidden' })), ['ann-0002'], 'by default only a hide by an administrator counts');
    const closedNow = (annotation) => Boolean(annotation.hidden) || Boolean(annotation.schedule);
    assert.deepEqual(ids(A.filterSigns(signs, { kind: 'hidden', isHidden: closedNow })), ['ann-0002', 'ann-0003'], 'the editor says which are hidden now');
    assert.deepEqual(ids(A.filterSigns(signs, { kind: 'hidden', floor: '1', isHidden: closedNow })), ['ann-0003']);
    assert.deepEqual(ids(A.filterSigns(signs, { query: 'hidden' })), ['ann-0002'], 'the word hidden finds them');
    assert.deepEqual(ids(A.filterSigns(signs, { kind: 'shop_sign', isHidden: closedNow })), ['ann-0001', 'ann-0003'], 'kinds keep their hidden ones');
});

test('a new sign is always on and shown; wrong hide or hours settings are reported', () => {
    const sign = A.createAnnotation('advertisement', { x: 1, y: 2, z: 0 }, { floor_code: 'G' });
    assert.equal(sign.hidden, false);
    assert.equal(sign.when_closed, 'hide');
    assert.equal(sign.schedule, null);
    assert.deepEqual(A.validateAnnotation(sign), []);
    assert.deepEqual(A.validateAnnotation({ ...sign, schedule: { type: 'weekly', days: [5], opens: '12:00', closes: '14:00' }, when_closed: 'show_closed', hidden: true }), []);
    assert.match(A.validateAnnotation({ ...sign, schedule: { type: 'daily', opens: '10:00' } }).join(), /closing time/);
    assert.match(A.validateAnnotation({ ...sign, when_closed: 'grey' }).join(), /when closed/);
    assert.match(A.validateAnnotation({ ...sign, hidden: 'yes' }).join(), /hidden/);
    const { annotations } = A.parse({ format: A.FORMAT, format_version: A.FORMAT_VERSION, annotations: [{ ...sign, id: 'ann-0001' }] });
    assert.equal(annotations.length, 1, 'older files without these fields still load');
});

test('shop_id is included on new annotations, validated, searchable by shop_name and tracked in merges', () => {
    const sign = A.createAnnotation('shop_sign', { x: 1, y: 2, z: 0 }, { floor_code: 'G' });
    assert.equal(sign.shop_id, null);
    assert.deepEqual(A.validateAnnotation({ ...sign, shop_id: 'shop-1', unit_code: 'G-101' }), []);
    assert.match(A.validateAnnotation({ ...sign, shop_id: 'bad shop id!' }).join(), /shop_id/);

    const base = [{ ...sign, id: 'ann-0001', shop_id: null, unit_code: 'G-101' }];
    const local = [{ ...sign, id: 'ann-0001', shop_id: 'shop-1', unit_code: 'G-101' }];
    const remote = [{ ...sign, id: 'ann-0001', shop_id: 'shop-2', unit_code: 'G-101' }];
    assert.deepEqual(A.mergeAnnotations(base, local, remote).conflicts, ['ann-0001']);

    assert.deepEqual(
        A.filterSigns([{ ...sign, id: 'ann-0001', text: 'Sign A', shop_name: 'Bookshop Example' }], { query: 'bookshop' }).map((s) => s.id),
        ['ann-0001'],
    );
});

test('a new shop entrance can bring its own shop sign, named after the shop and kept apart from the door', () => {
    const shop = { shop_id: 'shop-7', name: 'Gadget Hub', codes: ['G-101', 'G-102'] };
    const existing = [A.createAnnotation('shop_sign', { x: 0, y: 0, z: 0 }, { existing: [] })];
    const sign = A.doorShopSign({ x: 4.25, y: -1.5, z: 3 }, { shop, name: 'Side door', liftM: 2.8, floorCode: '1', existing, now: '2026-12-07T00:00:00Z' });

    assert.equal(sign.kind, 'shop_sign');
    assert.equal(sign.mount, 'wall');
    assert.equal(sign.floor_code, '1');
    assert.deepEqual(sign.position, { x: 4.25, y: -1.5, z: 3 });
    assert.deepEqual([sign.text, sign.shop_id, sign.shop_name, sign.unit_code, sign.lift_m], ['Gadget Hub', 'shop-7', 'Gadget Hub', 'G-101', 2.8]);
    assert.notEqual(sign.id, existing[0].id);
    assert.deepEqual(A.validateAnnotation(sign), []);

    // The unit the door was saved on wins over the shop's first unit.
    assert.equal(A.doorShopSign({ x: 0, y: 0, z: 0 }, { shop, unitCode: 'G-102' }).unit_code, 'G-102');

    // Without a shop it takes the entrance's name, then "Shop"; the height is kept between 0.5 m and 5 m.
    const unnamed = A.doorShopSign({ x: 0, y: 0, z: 0 }, { name: '  Kiosk door ', liftM: 9 });
    assert.deepEqual([unnamed.text, unnamed.shop_id, unnamed.unit_code, unnamed.lift_m], ['Kiosk door', null, null, 5]);
    assert.equal(A.doorShopSign({ x: 0, y: 0, z: 0 }, { liftM: 0.1 }).lift_m, 0.5);
    assert.equal(A.doorShopSign({ x: 0, y: 0, z: 0 }, { liftM: 'abc' }).lift_m, 2.4);
    assert.equal(A.doorShopSign({ x: 0, y: 0, z: 0 }).text, 'Shop');
    assert.equal(A.doorShopSign({ x: 0, y: 0, z: 0 }, { name: 'x'.repeat(80) }).text.length, 60);
});

test('an edited shop entrance is told which shop signs already hang at its door', () => {
    const door = { x: 4, y: -2, floor_code: 'G' };
    const atDoor = A.doorShopSign({ x: 4, y: -2, z: 0 }, { name: 'Fresh Mart', floorCode: 'G', existing: [] });
    const nearby = { ...A.createAnnotation('shop_sign', { x: 5, y: -1, z: 1 }, { floor_code: 'G', existing: [atDoor] }), text: 'Book Nook' };
    const farAway = { ...A.createAnnotation('shop_sign', { x: 7, y: -2, z: 1 }, { floor_code: 'G', existing: [atDoor, nearby] }), text: 'Far shop' };
    const upstairs = A.doorShopSign({ x: 4, y: -2, z: 3.3 }, { name: 'Upstairs', floorCode: 'F1', existing: [atDoor, nearby, farAway] });
    const advert = A.createAnnotation('advertisement', { x: 4, y: -2, z: 1 }, { floor_code: 'G', existing: [atDoor, nearby, farAway, upstairs] });

    // Within 1.5 m across the floor (1.41 m counts); further away, another floor or an advertisement do not.
    assert.deepEqual(A.signsAtDoor([atDoor, nearby, farAway, upstairs, advert], door).map((sign) => sign.text), ['Fresh Mart', 'Book Nook']);
    assert.deepEqual(A.signsAtDoor([atDoor, nearby], door, 0.5).map((sign) => sign.text), ['Fresh Mart']);
    assert.deepEqual(A.signsAtDoor([], door), []);
    assert.deepEqual(A.signsAtDoor(undefined, door), []);
});
