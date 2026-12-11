// Live map (DEC-030, Google Maps). Data from GET /api/v1/map with the login session (DEC-015), asked
// again every few seconds while the page is visible, so new requests and donors appear by themselves.
// Text from the API is set with textContent only. The lists work without Google (no key, no internet);
// the map is drawn when Google's script calls window.llInitMap.
(function () {
    const app = document.getElementById('live-map-app');
    if (!app) return;

    const status = app.querySelector('[data-map-status]');
    const requestList = app.querySelector('[data-request-list]');
    const donorList = app.querySelector('[data-donor-list]');
    const hospitalList = app.querySelector('[data-hospital-list]');
    const typeSummary = app.querySelector('[data-type-summary]');
    const bloodType = app.querySelector('#map_blood_type');
    const liveBadge = document.querySelector('[data-live-badge]');
    let mapNode = app.querySelector('[data-map]');
    const refreshMs = Math.max(10, parseInt(app.dataset.refresh, 10) || 30) * 1000;

    let point = null;      // { latitude, longitude } chosen by the user, or null (server picks the centre)
    let lastData = null;   // last API answer, drawn again once Google is ready
    let message = null;    // one-off status text for the next load
    let loading = false;
    let g = null;          // Google classes once loaded: { Map, InfoWindow, Circle, AdvancedMarkerElement }
    let map = null;
    let info = null;
    let shapes = [];       // markers and circles currently on the map
    let centred = false;   // the view follows the data only on the first load and after a new search point

    const round = (value) => Math.round(value * 100) / 100;
    const URGENCY = { critical: 'Critical', urgent: 'Urgent' };

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function ago(minutes) {
        if (minutes < 1) return 'just now';
        if (minutes < 60) return minutes + ' min ago';
        const hours = Math.floor(minutes / 60);
        if (hours < 24) return hours + ' h ago';
        return Math.floor(hours / 24) + ' d ago';
    }

    // "O+ ×2 · A- ×1"
    function typesText(types) {
        return Object.entries(types).map(([type, count]) => type + ' ×' + count).join(' · ');
    }

    function hospitalLabel(hospital) {
        return hospital.type === 'blood_bank' ? 'Blood bank' : 'Hospital';
    }

    // ---- Lists (always shown) ----

    function drawLists(data) {
        requestList.replaceChildren();
        donorList.replaceChildren();
        hospitalList.replaceChildren();
        typeSummary.replaceChildren();

        const requests = [];
        data.hospitals.forEach((hospital) => hospital.requests.forEach((r) => requests.push({ hospital, r })));
        requests.sort((a, b) => (a.r.urgency === b.r.urgency ? a.r.minutes_ago - b.r.minutes_ago : (a.r.urgency === 'critical' ? -1 : 1)));

        if (requests.length === 0) {
            requestList.append(element('li', 'list-group-item text-secondary small', 'No blood requests are looking for donors right now.'));
        }
        requests.forEach(({ hospital, r }) => {
            const item = element('li', 'list-group-item d-flex align-items-center gap-3');
            item.append(element('span', 'll-type-chip', r.blood_type));
            const text = element('span', 'flex-grow-1');
            text.append(
                element('span', 'd-block fw-semibold', hospital.name),
                element('span', 'd-block small text-secondary',
                    r.units + (r.units === 1 ? ' unit' : ' units') + ' · ' + r.status + ' · ' + ago(r.minutes_ago) + ' · about ' + hospital.distance_km + ' km')
            );
            const badge = element('span', 'badge ' + (r.urgency === 'critical' ? 'text-bg-danger' : 'text-bg-warning'), URGENCY[r.urgency] || r.urgency);
            item.append(text, badge);
            requestList.append(item);
        });

        // Available donors by blood type, over all areas.
        const totals = {};
        data.donor_areas.forEach((area) => Object.entries(area.blood_types).forEach(([type, count]) => {
            totals[type] = (totals[type] || 0) + count;
        }));
        Object.keys(totals).sort().forEach((type) => {
            typeSummary.append(element('span', 'badge rounded-pill ll-type-pill', type + ' · ' + totals[type] + (totals[type] === 1 ? ' donor' : ' donors')));
        });

        if (data.donor_areas.length === 0) {
            donorList.append(element('li', 'list-group-item text-secondary small', 'No available donors with a shared location match this filter yet.'));
        }
        data.donor_areas.forEach((area) => {
            const item = element('li', 'list-group-item d-flex justify-content-between align-items-center gap-2');
            item.append(
                element('span', 'fw-semibold', typesText(area.blood_types)),
                element('span', 'small text-secondary text-nowrap', 'about ' + area.distance_km + ' km')
            );
            donorList.append(item);
        });

        data.hospitals.forEach((hospital) => {
            const item = element('li', 'list-group-item d-flex justify-content-between align-items-center gap-2');
            const name = element('span', 'fw-semibold', hospital.name);
            if (hospital.requests.length > 0) {
                name.append(' ', element('span', 'badge text-bg-danger', hospital.requests.length + ' open'));
            }
            item.append(name, element('span', 'small text-secondary text-nowrap', hospitalLabel(hospital) + ' · about ' + hospital.distance_km + ' km'));
            hospitalList.append(item);
        });
    }

    // ---- Google map ----

    function openInfo(anchor, nodes) {
        const box = element('div', 'll-map-info');
        nodes.forEach((node) => box.append(node));
        info.setContent(box);
        info.open({ map, anchor });
    }

    function drawMap(data) {
        if (!map) return;
        shapes.forEach((shape) => { shape.map = null; if (shape.setMap) shape.setMap(null); });
        shapes = [];

        data.donor_areas.forEach((area) => {
            const position = { lat: area.latitude, lng: area.longitude };
            shapes.push(new g.Circle({
                map, center: position, radius: 600, clickable: false,
                strokeColor: '#d32f2f', strokeOpacity: 0.6, strokeWeight: 1, fillColor: '#d32f2f', fillOpacity: 0.15,
            }));

            const pin = element('div', 'll-pin ll-pin-donor');
            Object.entries(area.blood_types).forEach(([type, count]) => {
                pin.append(element('span', 'll-pin-type', type + (count > 1 ? ' ×' + count : '')));
            });
            const marker = new g.AdvancedMarkerElement({
                map, position, content: pin, gmpClickable: true,
                title: area.count + ' potential donor(s): ' + typesText(area.blood_types),
            });
            marker.addListener('click', () => openInfo(marker, [
                element('div', 'fw-semibold', area.count + (area.count === 1 ? ' potential donor' : ' potential donors')),
                element('div', '', typesText(area.blood_types)),
                element('div', 'small text-secondary', 'Approximate area, about ' + area.distance_km + ' km away'),
            ]));
            shapes.push(marker);
        });

        data.hospitals.forEach((hospital) => {
            const hasRequests = hospital.requests.length > 0;
            const pin = element('div', 'll-pin ' + (hasRequests ? 'll-pin-request' : 'll-pin-hospital'));
            const icon = element('i', 'bi ' + (hospital.type === 'blood_bank' ? 'bi-droplet-fill' : 'bi-hospital'));
            icon.setAttribute('aria-hidden', 'true');
            pin.append(icon);
            if (hasRequests) {
                const types = [...new Set(hospital.requests.map((r) => r.blood_type))];
                pin.append(element('span', 'll-pin-type', 'Needs ' + types.join(', ')));
            }

            const marker = new g.AdvancedMarkerElement({
                map, position: { lat: hospital.latitude, lng: hospital.longitude }, content: pin, gmpClickable: true,
                title: hospital.name, zIndex: hasRequests ? 1000 : 10,
            });
            marker.addListener('click', () => {
                const nodes = [
                    element('div', 'fw-semibold', hospital.name),
                    element('div', 'small text-secondary', hospitalLabel(hospital) + ' · about ' + hospital.distance_km + ' km'),
                ];
                if (!hasRequests) nodes.push(element('div', 'small mt-1', 'No open blood requests.'));
                hospital.requests.forEach((r) => nodes.push(element('div', 'small mt-1',
                    r.blood_type + ' · ' + r.units + (r.units === 1 ? ' unit' : ' units') + ' · ' + (URGENCY[r.urgency] || r.urgency) + ' · ' + ago(r.minutes_ago))));
                openInfo(marker, nodes);
            });
            shapes.push(marker);
        });

        const center = { lat: data.center.latitude, lng: data.center.longitude };
        if (data.center.source === 'user') {
            const dot = element('div', 'll-pin-me');
            dot.setAttribute('aria-hidden', 'true');
            shapes.push(new g.AdvancedMarkerElement({ map, position: center, content: dot, title: 'Search point', zIndex: 2000 }));
        }
        if (!centred) {
            map.panTo(center);
            centred = true;
        }
    }

    // Called by Google's script (callback=llInitMap).
    window.llInitMap = async function () {
        if (!mapNode) return;
        try {
            const { Map, InfoWindow, Circle } = await google.maps.importLibrary('maps');
            const { AdvancedMarkerElement } = await google.maps.importLibrary('marker');
            g = { Map, InfoWindow, Circle, AdvancedMarkerElement };
            map = new Map(mapNode, {
                center: { lat: parseFloat(app.dataset.centerLat), lng: parseFloat(app.dataset.centerLng) },
                zoom: 13,
                mapId: app.dataset.mapId || 'DEMO_MAP_ID',
                streetViewControl: false,
                mapTypeControl: false,
                fullscreenControl: true,
                clickableIcons: false,
            });
            info = new InfoWindow();
            map.addListener('click', (event) => {
                point = { latitude: round(event.latLng.lat()), longitude: round(event.latLng.lng()) };
                centred = false;
                message = 'Showing distances from the point you chose.';
                load();
            });
            if (lastData) drawMap(lastData);
        } catch (error) {
            mapOff('The map could not load. The lists below still update live.');
        }
    };

    // Google calls this when the key is wrong or not allowed for this address.
    window.gm_authFailure = function () {
        mapOff('Google Maps refused the key for this address. The lists below still update live.');
    };

    function mapOff(text) {
        if (mapNode) mapNode.remove();
        mapNode = null;
        map = null;
        const legend = app.querySelector('.ll-map-legend');
        if (legend) legend.remove();
        message = text;
        status.textContent = text;
    }

    // ---- Data ----

    function load() {
        if (loading) return;
        loading = true;
        const params = new URLSearchParams();
        if (bloodType.value) params.set('blood_type', bloodType.value);
        if (point) {
            params.set('latitude', point.latitude);
            params.set('longitude', point.longitude);
        }

        fetch(app.dataset.api + '?' + params.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((response) => (response.ok ? response.json() : Promise.reject(response)))
            .then((body) => {
                lastData = body.data;
                drawLists(body.data);
                drawMap(body.data);
                const time = new Date(body.data.updated_at).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', second: '2-digit' });
                const where = { user: 'your search point', profile: 'your saved location', default: 'Butuan City' }[body.data.center.source];
                status.textContent = (message ? message + ' ' : '') + body.data.request_count + ' open request(s), '
                    + body.data.donor_count + ' donor(s) nearby. Distances from ' + where + '. Updated ' + time + '.';
                message = null;
                if (liveBadge) liveBadge.classList.remove('ll-live-off');
            })
            .catch(() => {
                status.textContent = 'Could not update the map. It will try again shortly.';
                if (liveBadge) liveBadge.classList.add('ll-live-off');
            })
            .finally(() => { loading = false; });
    }

    bloodType.addEventListener('change', () => load());

    app.querySelector('[data-use-location]').addEventListener('click', () => {
        if (!navigator.geolocation) {
            status.textContent = 'This browser cannot share its location. Tap the map to choose a point.';
            return;
        }
        status.textContent = 'Getting your location…';
        navigator.geolocation.getCurrentPosition(
            (position) => {
                // Rounded before it leaves the browser: about 1 km is enough to measure distances.
                point = { latitude: round(position.coords.latitude), longitude: round(position.coords.longitude) };
                centred = false;
                message = 'Showing distances from you.';
                load();
            },
            () => { message = 'Location permission was denied. Tap the map to choose a point.'; load(); },
            { enableHighAccuracy: false, timeout: 10000, maximumAge: 600000 }
        );
    });

    // Live updates: only while the page is visible, and right away when the user comes back to it.
    setInterval(() => { if (!document.hidden) load(); }, refreshMs);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) load(); });

    load();
})();
