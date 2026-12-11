// Live map (DEC-030). Data from GET /api/v1/map with the login session (DEC-015), asked again every few
// seconds while the page is visible, so new requests and donors appear by themselves.
// The map is drawn with Google Maps when the page has a key (data-provider="google"), otherwise with the
// free OpenStreetMap through Leaflet; if Google refuses the key, the page switches to OpenStreetMap.
// Text from the API is set with textContent only. The lists work even when no map can load.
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
    const startCenter = { lat: parseFloat(app.dataset.centerLat), lng: parseFloat(app.dataset.centerLng) };

    let point = null;      // { latitude, longitude } chosen by the user, or null (server picks the centre)
    let lastData = null;   // last API answer, drawn again when a map becomes ready
    let message = null;    // one-off status text for the next load
    let loading = false;
    let renderer = null;   // the map in use: { clear, circle, marker, pan } (Google or OpenStreetMap)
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

    function unitsText(units) {
        return units + (units === 1 ? ' unit' : ' units');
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
                    unitsText(r.units) + ' · ' + r.status + ' · ' + ago(r.minutes_ago) + ' · about ' + hospital.distance_km + ' km')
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

    // ---- Map renderers: the same four functions for Google Maps and for OpenStreetMap ----

    function infoBox(nodes) {
        const box = element('div', 'll-map-info');
        nodes.forEach((node) => box.append(node));
        return box;
    }

    function choosePoint(lat, lng) {
        point = { latitude: round(lat), longitude: round(lng) };
        centred = false;
        message = 'Showing distances from the point you chose.';
        load();
    }

    function googleRenderer(lib) {
        const map = new lib.Map(mapNode, {
            center: startCenter,
            zoom: 13,
            mapId: app.dataset.mapId || 'DEMO_MAP_ID',
            streetViewControl: false,
            mapTypeControl: false,
            fullscreenControl: true,
            clickableIcons: false,
        });
        const info = new lib.InfoWindow();
        let shapes = [];
        map.addListener('click', (event) => choosePoint(event.latLng.lat(), event.latLng.lng()));

        return {
            clear() {
                shapes.forEach((shape) => (shape.setMap ? shape.setMap(null) : (shape.map = null)));
                shapes = [];
            },
            circle(position) {
                shapes.push(new lib.Circle({
                    map, center: position, radius: 600, clickable: false,
                    strokeColor: '#d32f2f', strokeOpacity: 0.6, strokeWeight: 1, fillColor: '#d32f2f', fillOpacity: 0.15,
                }));
            },
            marker(position, node, options) {
                const marker = new lib.AdvancedMarkerElement({
                    map, position, content: node, title: options.title, zIndex: options.zIndex || 0,
                    gmpClickable: Boolean(options.info),
                });
                if (options.info) {
                    marker.addListener('click', () => {
                        info.setContent(infoBox(options.info()));
                        info.open({ map, anchor: marker });
                    });
                }
                shapes.push(marker);
            },
            pan(position) { map.panTo(position); },
        };
    }

    function osmRenderer() {
        const map = L.map(mapNode).setView([startCenter.lat, startCenter.lng], 13);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        }).addTo(map);
        const layer = L.layerGroup().addTo(map);
        map.on('click', (event) => choosePoint(event.latlng.lat, event.latlng.lng));

        return {
            clear() { layer.clearLayers(); },
            circle(position) {
                L.circle([position.lat, position.lng], {
                    radius: 600, interactive: false, color: '#d32f2f', opacity: 0.6, weight: 1, fillColor: '#d32f2f', fillOpacity: 0.15,
                }).addTo(layer);
            },
            marker(position, node, options) {
                // The pin's tip sits on the point, like Google's markers (see .ll-divicon in lifeline.css).
                const icon = L.divIcon({
                    html: node, className: 'll-divicon' + (options.dot ? ' ll-divicon-dot' : ''),
                    iconSize: null, iconAnchor: [0, 0], popupAnchor: [0, -30],
                });
                const marker = L.marker([position.lat, position.lng], {
                    icon, title: options.title, zIndexOffset: options.zIndex || 0, keyboard: Boolean(options.info),
                    interactive: Boolean(options.info),
                });
                if (options.info) marker.bindPopup(() => infoBox(options.info()));
                marker.addTo(layer);
            },
            pan(position) { map.panTo([position.lat, position.lng]); },
        };
    }

    function drawMap(data) {
        if (!renderer) return;
        renderer.clear();

        data.donor_areas.forEach((area) => {
            const position = { lat: area.latitude, lng: area.longitude };
            renderer.circle(position);

            const pin = element('div', 'll-pin ll-pin-donor');
            Object.entries(area.blood_types).forEach(([type, count]) => {
                pin.append(element('span', 'll-pin-type', type + (count > 1 ? ' ×' + count : '')));
            });
            renderer.marker(position, pin, {
                title: area.count + ' potential donor(s): ' + typesText(area.blood_types),
                info: () => [
                    element('div', 'fw-semibold', area.count + (area.count === 1 ? ' potential donor' : ' potential donors')),
                    element('div', '', typesText(area.blood_types)),
                    element('div', 'small text-secondary', 'Approximate area, about ' + area.distance_km + ' km away'),
                ],
            });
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

            renderer.marker({ lat: hospital.latitude, lng: hospital.longitude }, pin, {
                title: hospital.name,
                zIndex: hasRequests ? 1000 : 10,
                info: () => {
                    const nodes = [
                        element('div', 'fw-semibold', hospital.name),
                        element('div', 'small text-secondary', hospitalLabel(hospital) + ' · about ' + hospital.distance_km + ' km'),
                    ];
                    if (!hasRequests) nodes.push(element('div', 'small mt-1', 'No open blood requests.'));
                    hospital.requests.forEach((r) => nodes.push(element('div', 'small mt-1',
                        r.blood_type + ' · ' + unitsText(r.units) + ' · ' + (URGENCY[r.urgency] || r.urgency) + ' · ' + ago(r.minutes_ago))));
                    return nodes;
                },
            });
        });

        const center = { lat: data.center.latitude, lng: data.center.longitude };
        if (data.center.source === 'user') {
            const dot = element('div', 'll-pin-me');
            dot.setAttribute('aria-hidden', 'true');
            renderer.marker(center, dot, { title: 'Search point', zIndex: 2000, dot: true });
        }
        if (!centred) {
            renderer.pan(center);
            centred = true;
        }
    }

    // ---- Choosing the map ----

    function useOpenStreetMap(reason) {
        if (!mapNode) return;
        if (!window.L) {
            mapNode.remove();
            mapNode = null;
            const legend = app.querySelector('.ll-map-legend');
            if (legend) legend.remove();
            status.textContent = 'The map could not load. The lists below still update live.';
            return;
        }
        // Google may have filled the box already: start again with an empty one.
        const fresh = mapNode.cloneNode(false);
        mapNode.replaceWith(fresh);
        mapNode = fresh;
        renderer = osmRenderer();
        centred = false;
        if (reason) {
            message = reason;
            status.textContent = reason;
        }
        if (lastData) drawMap(lastData);
    }

    // Called by Google's script (callback=llInitMap) when the page has a Google key.
    window.llInitMap = async function () {
        if (!mapNode) return;
        try {
            const { Map, InfoWindow, Circle } = await google.maps.importLibrary('maps');
            const { AdvancedMarkerElement } = await google.maps.importLibrary('marker');
            renderer = googleRenderer({ Map, InfoWindow, Circle, AdvancedMarkerElement });
            if (lastData) drawMap(lastData);
        } catch (error) {
            useOpenStreetMap('Google Maps could not load, so the free OpenStreetMap is shown.');
        }
    };

    // Google calls this when the key is wrong, has no billing, or is not allowed for this address.
    window.gm_authFailure = function () {
        useOpenStreetMap('Google Maps refused the key, so the free OpenStreetMap is shown.');
    };

    if (app.dataset.provider !== 'google') useOpenStreetMap();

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
