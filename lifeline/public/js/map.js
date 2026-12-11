// Live map (DEC-030). Data from GET /api/v1/map with the login session (DEC-015), asked again every few
// seconds while the page is visible, so new requests and donors appear by themselves.
// The map is drawn with Google Maps when the page has a key (data-provider="google"), otherwise with the
// free OpenStreetMap through Leaflet; if Google refuses the key, the page switches to OpenStreetMap.
// Text from the API is set with textContent only. The lists work even when no map can load.
// DEC-031: "Near me" follows the device (watchPosition): the blue "You are here" dot moves with the user and
// the nearest hospitals are worked out again on every move. The exact position stays in this page; only a
// point rounded to about 1 km goes to the server, and only when the user enters a new ~1 km square.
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
    let me = null;         // the device's exact position { lat, lng, accuracy }: never sent anywhere
    let watchId = null;    // set while "Near me" follows the device
    let follow = true;     // the map keeps the user in view until they drag it
    let nearestName = null;

    const nearestList = app.querySelector('[data-nearest-list]');
    const nearMeButton = app.querySelector('[data-use-location]');
    const round = (value) => Math.round(value * 100) / 100;
    const URGENCY = { critical: 'Critical', urgent: 'Urgent' };
    const FOLLOW_ZOOM = 17; // street level: a few steps of walking visibly move the map

    function km(lat1, lng1, lat2, lng2) {
        const rad = Math.PI / 180;
        const a = Math.sin((lat2 - lat1) * rad / 2) ** 2
            + Math.cos(lat1 * rad) * Math.cos(lat2 * rad) * Math.sin((lng2 - lng1) * rad / 2) ** 2;
        return 6371 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    function distanceText(value) {
        return value < 1 ? Math.max(50, Math.round(value * 1000 / 50) * 50) + ' m' : value.toFixed(1) + ' km';
    }

    // From the device when "Near me" is on (exact, in the browser), otherwise the server's whole-km figure.
    function hospitalDistance(hospital) {
        return me ? km(me.lat, me.lng, hospital.latitude, hospital.longitude) : hospital.distance_km;
    }

    function hospitalDistanceText(hospital) {
        return me ? distanceText(hospitalDistance(hospital)) : 'about ' + hospital.distance_km + ' km';
    }

    // Google Maps directions from wherever the phone is; works without an API key.
    function directionsUrl(hospital) {
        return 'https://www.google.com/maps/dir/?api=1&destination=' + hospital.latitude + ',' + hospital.longitude;
    }

    // Tap-to-call (DEC-032): only digits and + go into the tel: link.
    function callLink(hospital, className) {
        const link = element('a', className, 'Call');
        link.href = 'tel:' + String(hospital.phone).replace(/[^0-9+]/g, '');
        link.setAttribute('aria-label', 'Call ' + hospital.name + ' (' + hospital.phone + ')');
        return link;
    }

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
                    unitsText(r.units) + ' · ' + r.status + ' · ' + ago(r.minutes_ago) + ' · ' + hospitalDistanceText(hospital))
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

        byDistance(data.hospitals).forEach((hospital) => {
            const item = element('li', 'list-group-item d-flex justify-content-between align-items-center gap-2');
            const name = element('span', 'fw-semibold', hospital.name);
            if (hospital.requests.length > 0) {
                name.append(' ', element('span', 'badge text-bg-danger', hospital.requests.length + ' open'));
            }
            item.append(name, element('span', 'small text-secondary text-nowrap', hospitalLabel(hospital) + ' · ' + hospitalDistanceText(hospital)));
            hospitalList.append(item);
        });

        drawNearest(data);
    }

    function byDistance(hospitals) {
        return [...hospitals].sort((a, b) => hospitalDistance(a) - hospitalDistance(b));
    }

    // "Hospitals near you now": the three nearest, worked out again on every move of the device.
    function drawNearest(data) {
        if (!nearestList) return;
        nearestList.replaceChildren();
        if (!me) {
            nearestList.append(element('li', 'list-group-item text-secondary small',
                'Tap "Near me" to see the hospitals and blood banks closest to where you are now.'));
            return;
        }
        byDistance(data.hospitals).slice(0, 3).forEach((hospital, index) => {
            const item = element('li', 'list-group-item d-flex align-items-center gap-3' + (index === 0 ? ' ll-nearest-first' : ''));
            const text = element('span', 'flex-grow-1');
            const name = element('span', 'd-block fw-semibold', hospital.name);
            if (index === 0) name.prepend(element('span', 'badge text-bg-primary me-1', 'Nearest'));
            text.append(name, element('span', 'd-block small text-secondary',
                hospitalLabel(hospital) + ' · ' + distanceText(hospitalDistance(hospital)) + ' from you'
                + (hospital.requests.length > 0 ? ' · ' + hospital.requests.length + ' open request(s)' : '')));
            const link = element('a', 'btn btn-sm btn-outline-primary text-nowrap', 'Directions');
            link.href = directionsUrl(hospital);
            link.target = '_blank';
            link.rel = 'noopener';
            link.setAttribute('aria-label', 'Directions to ' + hospital.name);
            const actions = element('span', 'd-flex flex-column gap-1');
            actions.append(link);
            if (hospital.phone) actions.append(callLink(hospital, 'btn btn-sm btn-outline-secondary text-nowrap'));
            item.append(text, actions);
            nearestList.append(item);
        });
    }

    // ---- Map renderers: the same four functions for Google Maps and for OpenStreetMap ----

    function infoBox(nodes) {
        const box = element('div', 'll-map-info');
        nodes.forEach((node) => box.append(node));
        return box;
    }

    function choosePoint(lat, lng) {
        stopTracking();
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
        let meMarker = null;
        let meCircle = null;
        map.addListener('click', (event) => choosePoint(event.latLng.lat(), event.latLng.lng()));
        map.addListener('dragstart', stopFollowing);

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
            zoomTo(position, zoom) { map.setZoom(zoom); map.panTo(position); },
            // The moving "You are here" dot: kept apart from clear(), so it never flickers on a data refresh.
            me(position, accuracy) {
                if (!position) {
                    if (meMarker) meMarker.map = null;
                    if (meCircle) meCircle.setMap(null);
                    meMarker = meCircle = null;
                    return;
                }
                if (!meMarker) {
                    meMarker = new lib.AdvancedMarkerElement({ map, position, content: meDot(), title: 'You are here', zIndex: 3000 });
                    meCircle = new lib.Circle({
                        map, center: position, radius: accuracy, clickable: false,
                        strokeColor: '#1565c0', strokeOpacity: 0.4, strokeWeight: 1, fillColor: '#1565c0', fillOpacity: 0.1,
                    });
                } else {
                    meMarker.position = position;
                    meCircle.setCenter(position);
                    meCircle.setRadius(accuracy);
                }
            },
        };
    }

    function meDot() {
        const dot = element('div', 'll-pin-me ll-pin-me-live');
        dot.setAttribute('aria-hidden', 'true');
        return dot;
    }

    function osmRenderer() {
        const map = L.map(mapNode).setView([startCenter.lat, startCenter.lng], 13);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        }).addTo(map);
        const layer = L.layerGroup().addTo(map);
        let meMarker = null;
        let meCircle = null;
        map.on('click', (event) => choosePoint(event.latlng.lat, event.latlng.lng));
        map.on('dragstart', stopFollowing);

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
            zoomTo(position, zoom) { map.setView([position.lat, position.lng], zoom, { animate: true }); },
            me(position, accuracy) {
                if (!position) {
                    if (meMarker) meMarker.remove();
                    if (meCircle) meCircle.remove();
                    meMarker = meCircle = null;
                    return;
                }
                const at = [position.lat, position.lng];
                if (!meMarker) {
                    meCircle = L.circle(at, {
                        radius: accuracy, interactive: false, color: '#1565c0', opacity: 0.4, weight: 1, fillColor: '#1565c0', fillOpacity: 0.1,
                    }).addTo(map);
                    meMarker = L.marker(at, {
                        icon: L.divIcon({ html: meDot(), className: 'll-divicon ll-divicon-dot', iconSize: null, iconAnchor: [0, 0] }),
                        title: 'You are here', zIndexOffset: 3000, keyboard: false, interactive: false,
                    }).addTo(map);
                } else {
                    meMarker.setLatLng(at);
                    meCircle.setLatLng(at).setRadius(accuracy);
                }
            },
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

        nearestName = me && data.hospitals.length > 0 ? byDistance(data.hospitals)[0].name : null;

        data.hospitals.forEach((hospital) => {
            const hasRequests = hospital.requests.length > 0;
            const isNearest = hospital.name === nearestName;
            const pin = element('div', 'll-pin ' + (hasRequests ? 'll-pin-request' : 'll-pin-hospital') + (isNearest ? ' ll-pin-nearest' : ''));
            const icon = element('i', 'bi ' + (hospital.type === 'blood_bank' ? 'bi-droplet-fill' : 'bi-hospital'));
            icon.setAttribute('aria-hidden', 'true');
            pin.append(icon);
            if (isNearest) pin.append(element('span', 'll-pin-type', 'Nearest · ' + distanceText(hospitalDistance(hospital))));
            if (hasRequests) {
                const types = [...new Set(hospital.requests.map((r) => r.blood_type))];
                pin.append(element('span', 'll-pin-type', 'Needs ' + types.join(', ')));
            }

            renderer.marker({ lat: hospital.latitude, lng: hospital.longitude }, pin, {
                title: hospital.name,
                zIndex: isNearest ? 1500 : (hasRequests ? 1000 : 10),
                info: () => {
                    const nodes = [
                        element('div', 'fw-semibold', hospital.name),
                        element('div', 'small text-secondary', hospitalLabel(hospital) + ' · ' + hospitalDistanceText(hospital)),
                    ];
                    if (!hasRequests) nodes.push(element('div', 'small mt-1', 'No open blood requests.'));
                    hospital.requests.forEach((r) => nodes.push(element('div', 'small mt-1',
                        r.blood_type + ' · ' + unitsText(r.units) + ' · ' + (URGENCY[r.urgency] || r.urgency) + ' · ' + ago(r.minutes_ago))));
                    const link = element('a', 'd-inline-block small mt-1', 'Directions');
                    link.href = directionsUrl(hospital);
                    link.target = '_blank';
                    link.rel = 'noopener';
                    nodes.push(link);
                    if (hospital.phone) nodes.push(document.createTextNode(' · '), callLink(hospital, 'd-inline-block small mt-1'));
                    return nodes;
                },
            });
        });

        // Following the device: the live dot stands for the user, and the view stays on them.
        renderer.me(me ? { lat: me.lat, lng: me.lng } : null, me ? me.accuracy : 0);
        if (me) {
            if (follow) renderer.pan({ lat: me.lat, lng: me.lng });
            centred = true;
            return;
        }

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

    // A load asked for while one is running (new search point, blood type, first GPS fix) runs right after it,
    // so the newer point is never dropped.
    let loadAgain = false;

    function load() {
        if (loading) { loadAgain = true; return; }
        loading = true;
        loadAgain = false;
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
                const where = watchId !== null ? 'where you are now'
                    : { user: 'your search point', profile: 'your saved location', default: 'Butuan City' }[body.data.center.source];
                status.textContent = (message ? message + ' ' : '') + body.data.request_count + ' open request(s), '
                    + body.data.donor_count + ' donor(s) nearby. Distances from ' + where + '. Updated ' + time + '.';
                message = null;
                if (liveBadge) liveBadge.classList.remove('ll-live-off');
            })
            .catch(() => {
                status.textContent = 'Could not update the map. It will try again shortly.';
                if (liveBadge) liveBadge.classList.add('ll-live-off');
            })
            .finally(() => {
                loading = false;
                if (loadAgain) load();
            });
    }

    bloodType.addEventListener('change', () => load());

    // ---- Following the device ("Near me", DEC-031) ----

    function setButton(on) {
        nearMeButton.setAttribute('aria-pressed', on ? 'true' : 'false');
        nearMeButton.classList.toggle('btn-danger', on);
        nearMeButton.classList.toggle('btn-outline-danger', !on);
    }

    let shownDistances = null;

    function moved(position) {
        const first = me === null;
        me = { lat: position.coords.latitude, lng: position.coords.longitude, accuracy: Math.min(position.coords.accuracy || 50, 2000) };

        // Rounded before it leaves the browser: the server is asked again only in a new ~1 km square.
        const square = { latitude: round(me.lat), longitude: round(me.lng) };
        const newSquare = !point || point.latitude !== square.latitude || point.longitude !== square.longitude;
        point = square;

        if (first) message = 'Following your location: the map moves with you and the nearest hospitals update as you walk.';
        if (newSquare) load();

        // Every step: only the dot moves and the map slides along (street level on the first fix), so open
        // info boxes stay open. The pins are drawn again only when a different hospital becomes the nearest.
        const here = { lat: me.lat, lng: me.lng };
        if (renderer) {
            renderer.me(here, me.accuracy);
            if (follow) {
                if (first) renderer.zoomTo(here, FOLLOW_ZOOM);
                else renderer.pan(here);
            }
        }
        if (lastData) {
            // The lists are rebuilt only when a shown distance or the order changes (every ~50 m of walking),
            // not on every GPS step, so a tap on "Directions" is not lost to a list being replaced under it.
            const shown = byDistance(lastData.hospitals).map((h) => h.name + ' ' + hospitalDistanceText(h)).join('|');
            if (first || shown !== shownDistances) {
                shownDistances = shown;
                drawLists(lastData);
            }
            const nearest = lastData.hospitals.length > 0 ? byDistance(lastData.hospitals)[0].name : null;
            if (first || nearest !== nearestName) drawMap(lastData);
        }
    }

    // Phones turn the screen off after a short while; keep it on while the map follows the user.
    // One lock at a time: tapping "Near me" again must not take a second lock that stopTracking() never frees,
    // and a lock that arrives after tracking stopped is let go at once.
    let wakeLock = null;
    function keepScreenOn() {
        if (!('wakeLock' in navigator) || watchId === null || document.hidden) return;
        if (wakeLock && !wakeLock.released) return;
        navigator.wakeLock.request('screen').then((lock) => {
            if (watchId === null) { lock.release().catch(() => {}); return; }
            if (wakeLock && !wakeLock.released) wakeLock.release().catch(() => {});
            wakeLock = lock;
        }).catch(() => {});
    }
    document.addEventListener('visibilitychange', () => { if (!document.hidden) keepScreenOn(); });

    function startTracking() {
        if (!navigator.geolocation) {
            status.textContent = 'This browser cannot share its location. Tap the map to choose a point.';
            return;
        }
        follow = true;
        if (watchId !== null) {
            // Already tracking: "Near me" brings the view back after the user dragged the map away.
            if (me && renderer) renderer.zoomTo({ lat: me.lat, lng: me.lng }, FOLLOW_ZOOM);
            status.textContent = 'Following you again.';
            keepScreenOn();
            return;
        }
        status.textContent = 'Getting your location…';
        setButton(true);
        watchId = navigator.geolocation.watchPosition(
            moved,
            (error) => {
                // A slow or lost GPS fix (indoors, tunnels) is not a reason to stop following: keep waiting.
                if (error.code !== error.PERMISSION_DENIED) {
                    if (!me) status.textContent = 'Still looking for your location… Make sure location (GPS) is on.';
                    return;
                }
                stopTracking();
                message = 'Location permission was denied. Tap the map to choose a point.';
                load();
            },
            { enableHighAccuracy: true, maximumAge: 3000 }
        );
        keepScreenOn();
    }

    function stopTracking() {
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        watchId = null;
        me = null;
        nearestName = null;
        setButton(false);
        if (wakeLock) wakeLock.release().catch(() => {});
        wakeLock = null;
        if (renderer) renderer.me(null, 0);
        if (lastData) drawNearest(lastData);
    }

    // Dragging the map lets the user look around; "Near me" brings the view back to them.
    function stopFollowing() {
        if (watchId === null || !follow) return;
        follow = false;
        status.textContent = 'Map paused so you can look around. Tap "Near me" to follow you again.';
    }

    nearMeButton.addEventListener('click', startTracking);

    // "The system reacts to where I am now": if the browser already allows location, follow at once.
    if (navigator.permissions && navigator.geolocation) {
        navigator.permissions.query({ name: 'geolocation' })
            .then((result) => { if (result.state === 'granted') startTracking(); })
            .catch(() => {});
    }

    // Live updates: only while the page is visible, and right away when the user comes back to it.
    setInterval(() => { if (!document.hidden) load(); }, refreshMs);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) load(); });

    load();
})();
