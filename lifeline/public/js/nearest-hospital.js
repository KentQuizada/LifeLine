// Emergency request form (DEC-031): "Nearest to me" sorts the hospital list by distance from the device
// and selects the nearest one. The location is used only in this page; it is never sent to the server.
// If the browser already has location permission, this runs by itself when the form opens.
(function () {
    const box = document.querySelector('[data-nearest-hospital]');
    if (!box) return;

    const select = box.querySelector('#hospital_id');
    const status = box.querySelector('[data-nearest-status]');
    const button = box.querySelector('[data-use-location]');

    // No location in this browser (or not a secure page): hide the button rather than show one that does nothing.
    if (!navigator.geolocation) {
        button.hidden = true;
        return;
    }

    function km(lat1, lng1, lat2, lng2) {
        const rad = Math.PI / 180;
        const a = Math.sin((lat2 - lat1) * rad / 2) ** 2
            + Math.cos(lat1 * rad) * Math.cos(lat2 * rad) * Math.sin((lng2 - lng1) * rad / 2) ** 2;
        return 6371 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    function distanceText(value) {
        return value < 1 ? Math.max(50, Math.round(value * 1000 / 50) * 50) + ' m' : value.toFixed(1) + ' km';
    }

    function sortByDistance(lat, lng) {
        const options = [...select.options].filter((option) => option.value !== '' && option.dataset.lat);
        options.forEach((option) => {
            option.distance = km(lat, lng, parseFloat(option.dataset.lat), parseFloat(option.dataset.lng));
            option.textContent = option.dataset.name + ' · ' + distanceText(option.distance);
        });
        options.sort((a, b) => a.distance - b.distance).forEach((option) => select.append(option));
        if (options.length === 0) return;

        // Keep the requester's own choice after a validation error; otherwise pick the nearest.
        if (select.value === '') select.value = options[0].value;
        status.textContent = 'Nearest to you: ' + options[0].dataset.name + ' (' + distanceText(options[0].distance)
            + '). The list is sorted by distance; you can choose another.';
    }

    function locate() {
        status.textContent = 'Finding the hospitals nearest to you…';
        navigator.geolocation.getCurrentPosition(
            (position) => sortByDistance(position.coords.latitude, position.coords.longitude),
            () => { status.textContent = 'Location is off or was denied. Choose the hospital from the list.'; },
            { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 }
        );
    }

    button.addEventListener('click', locate);

    if (navigator.permissions) {
        navigator.permissions.query({ name: 'geolocation' })
            .then((result) => { if (result.state === 'granted') locate(); })
            .catch(() => {});
    }
})();
