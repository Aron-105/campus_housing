// Each public result is a property. Never send the underlying rooms to the map.
function addPropertyPins(map, cards) {
    const root = map.getContainer();
    const campus = [34.0224, -118.2851];
    const pins = [];
    const preview = L.DomUtil.create('div', 'map-preview', root);
    preview.hidden = true;
    preview.id = 'property-preview';
    const link = L.DomUtil.create('a', '', preview);
    const photo = L.DomUtil.create('img', '', link);
    photo.alt = '';
    const name = L.DomUtil.create('strong', '', link);
    const rate = L.DomUtil.create('span', '', link);
    const dismiss = L.DomUtil.create('button', '', preview);
    dismiss.type = 'button';
    dismiss.setAttribute('aria-label', 'Close property preview');
    dismiss.textContent = '×';
    L.DomEvent.disableClickPropagation(preview);
    let active, pinned, timer;

    function close() {
        clearTimeout(timer);
        active?.button.setAttribute('aria-expanded', 'false');
        preview.hidden = true;
        active = pinned = null;
    }

    function leave() {
        clearTimeout(timer);
        if (!pinned) timer = setTimeout(close, 220);
    }

    function open(pin, lock = false) {
        clearTimeout(timer);
        if (active !== pin) close();
        active = pin;
        pinned = lock || pinned;
        const {button, card, x, y} = pin;
        button.setAttribute('aria-expanded', 'true');
        link.href = card.querySelector('h3 a').href;
        name.textContent = card.querySelector('h3').textContent;
        rate.textContent = card.querySelector('.price').textContent;
        photo.src = card.querySelector('img').src;
        preview.hidden = false;
        const {width, height} = preview.getBoundingClientRect();
        const left = Math.max(8, Math.min(root.clientWidth - width - 8, x - width / 2));
        const top = y >= height + 28 ? y - height - 22 : y + 22;
        preview.style.left = left + 'px';
        preview.style.top = Math.min(root.clientHeight - height - 8, top) + 'px';
    }

    dismiss.onclick = close;
    root.addEventListener('focusout', e => {
        if (!root.contains(e.relatedTarget)) close();
    });
    preview.onpointerenter = () => clearTimeout(timer);
    preview.onpointerleave = leave;
    root.addEventListener('keydown', e => {
        if (e.key === 'Escape' && active) {
            active.button.focus({preventScroll:true});
            close();
        }
    });
    map.on('click movestart', close);
    for (const card of cards) {
        const {lat, lng, price} = card.dataset;
        if (!lat || !lng || !Number.isFinite(+lat) || !Number.isFinite(+lng)) continue;
        const button = L.DomUtil.create('button', 'price-pin', root);
        const pin = {card, button, location:[+lat,+lng]};
        pins.push(pin);
        button.type = 'button';
        button.textContent = price;
        button.classList.toggle('unit-rate', card.dataset.basis === 'Per Unit');
        button.setAttribute('aria-label', card.querySelector('h3').textContent + ', ' + card.querySelector('.price').textContent);
        button.setAttribute('aria-expanded', 'false');
        button.setAttribute('aria-controls', preview.id);
        L.DomEvent.disableClickPropagation(button);
        button.onpointerenter = e => { if (e.pointerType === 'mouse' && !pinned) open(pin); };
        button.onpointerleave = leave;
        button.onclick = e => {
            if (active === pin && pinned) return close();
            open(pin, true);
            if (e.detail === 0) link.focus({preventScroll:true});
        };
    }

    // Keep the property's coordinate inside its price pill. If the block
    // is too dense, use a compact marker there until the user zooms in.
    function layout() {
        const {x:w, y:h} = map.getSize();
        const occupied = [map.latLngToContainerPoint(campus)];
        const compact = [];
        const points = pins.map(pin => map.latLngToContainerPoint(pin.location));
        pins.forEach((pin, i) => {
            const {button} = pin;
            const point = points[i];
            button.hidden = point.x < 0 || point.y < 0 || point.x > w || point.y > h;
            if (button.hidden) return;
            const positions = [[0,0],[0,-15],[0,15],[-33,0],[33,0],[-29,-14],[29,-14],[-29,14],[29,14]];
            const place = positions.map(([dx,dy]) => point.add([dx,dy])).find(({x,y}) =>
                x >= 36 && x <= w-36 && y >= 17 && y <= h-28 &&
                !occupied.some(p => Math.abs(p.x-x)<73 && Math.abs(p.y-y)<35) &&
                !compact.some(p => Math.abs(p.x-x)<43 && Math.abs(p.y-y)<24) &&
                !points.some((p,j) => j > i && Math.abs(p.x-x)<41 && Math.abs(p.y-y)<22)
            );
            button.classList.toggle('compact', !place);
            let position = place;
            if (place) {
                occupied.push(place);
            } else {
                // Adjacent footprints can share a map pixel. Separate their
                // hit areas by at most one marker width, with no leader lines.
                const offsets = [[0,0],[0,-7],[0,7],[7,0],[-7,0],[0,-14],[0,14],[14,0],[-14,0]];
                position = offsets.map(offset => point.add(offset)).find(({x,y}) =>
                    !compact.some(p => Math.abs(p.x-x)<15 && Math.abs(p.y-y)<15) &&
                    !occupied.some(p => Math.abs(p.x-x)<42 && Math.abs(p.y-y)<23)
                ) || point;
                compact.push(position);
            }
            pin.x = position.x;
            pin.y = position.y;
            button.style.left = pin.x+'px';
            button.style.top = pin.y+'px';
        });
    }
    if (pins.length) map.fitBounds([campus, ...pins.map(p => p.location)], {padding:[54,55],maxZoom:16,animate:false});
    map.on('moveend resize',layout);
    map.on('movestart', () => pins.forEach(p => { p.button.hidden = true; }));
    layout();
}
