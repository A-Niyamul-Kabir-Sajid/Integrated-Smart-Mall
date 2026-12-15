/**
 * "Near me" questions on the assistant page (ISM-206). When the latest
 * answer waits for a location, its "Set my location" button opens the
 * page's Set My Location scanner, and once a place is set the question is
 * asked again through the normal form, once. Older answers never ask again,
 * a cleared place asks nothing, and nothing is sent while a question is
 * already on its way.
 *
 * @param {HTMLElement} root  the assistant page, holding the conversation, the location card and the question form
 * @returns {{ stop: () => void }}
 */
export function mountNearbyQuestions(root) {
    const onClick = (event) => {
        if (!event.target.closest('[data-nearby-set-location]')) return;

        const scan = root.querySelector('[data-my-location] [data-location-scan]');
        if (!scan) return;

        scan.scrollIntoView({ block: 'center' });
        scan.click();
    };

    const onLocationChanged = (event) => {
        const waiting = root.querySelector('#latest [data-nearby-reask]');
        const input = root.querySelector('#assistant-message');
        const sending = root.querySelector('[data-assistant-question][aria-busy="true"]');
        if (!event.detail || !event.detail.start || !waiting || !input || !input.form || sending) return;

        input.value = waiting.dataset.nearbyReask;
        waiting.removeAttribute('data-nearby-reask');
        input.form.requestSubmit();
    };

    root.addEventListener('click', onClick);
    document.addEventListener('ism:location-changed', onLocationChanged);

    return {
        stop() {
            root.removeEventListener('click', onClick);
            document.removeEventListener('ism:location-changed', onLocationChanged);
        },
    };
}

document.querySelectorAll('[data-assistant-questions]').forEach((root) => mountNearbyQuestions(root));
