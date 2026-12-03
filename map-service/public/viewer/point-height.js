export function pointHeightField(initial, isQr, onInput) {
    const label = document.createElement('label');
    const readout = document.createElement('span');
    const slider = document.createElement('input');
    Object.assign(slider, { type: 'range', min: isQr ? '0.2' : '0', max: isQr ? '3' : '10', step: '0.01', value: String(initial) });
    function display() {
        readout.textContent = Number(slider.value).toFixed(2) + ' m above the floor';
        slider.setAttribute('aria-valuetext', readout.textContent);
    }
    display();
    slider.addEventListener('input', () => {
        display();
        onInput(Number(slider.value));
    });
    label.append('Marker height', readout, slider);
    return label;
}

// The marker group is anchored at floor elevation. Three.js uses Y for height.
export function setMarkerHeight(stem, head, metres) {
    stem.visible = metres > 0;
    stem.scale.y = metres;
    stem.position.y = metres / 2;
    head.position.y = metres;
}
