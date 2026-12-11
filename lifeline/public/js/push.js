// Phone push notifications (DEC-029). Loaded on every signed-in donor/requester page (layouts/app).
// - [data-push-settings] cards (Profile, Alerts) turn push on or off for this browser.
// - On any page, a browser that already has push on is linked to the current login once per session,
//   so after logging in again (or as another user) the alerts go to the right account.
// The browser's push subscription is sent to /api/v1/push-subscriptions with the CSRF token (DEC-015).
(function () {
    const script = document.currentScript;
    if (!script) return;

    const config = script.dataset;
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const cards = Array.from(document.querySelectorAll('[data-push-settings]'));
    const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

    const isIos = /iPad|iPhone|iPod/.test(navigator.userAgent) ||
        (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

    // The server key is base64url; the browser wants raw bytes.
    function keyBytes(base64url) {
        const padded = (base64url + '='.repeat((4 - (base64url.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
        const raw = atob(padded);
        return Uint8Array.from(raw, (character) => character.charCodeAt(0));
    }

    function send(method, url, body) {
        return fetch(url, {
            method: method,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify(body),
        }).then((response) => (response.ok ? response : Promise.reject(response)));
    }

    function save(subscription) {
        const encodings = PushManager.supportedContentEncodings || ['aesgcm'];
        return send('POST', config.store, Object.assign(subscription.toJSON(), {
            content_encoding: encodings.includes('aes128gcm') ? 'aes128gcm' : 'aesgcm',
        }));
    }

    function render(state) {
        const texts = {
            on: 'On for this device. You will get a notification for every new alert.',
            off: 'Get alerts on this phone or computer even when LifeLine is closed.',
            blocked: 'Notifications are blocked for LifeLine in this browser. Allow them in the browser\'s site settings, then reload.',
            unsupported: isIos
                ? 'On iPhone, first add LifeLine to your Home Screen (Share, then Add to Home Screen) and open it from there.'
                : 'This browser cannot show notifications. Try Chrome, Edge or Firefox.',
            busy: 'Please wait…',
            failed: 'Could not change phone notifications. Check your connection and try again.',
        };
        cards.forEach((card) => {
            card.querySelector('[data-push-status]').textContent = texts[state];
            const button = card.querySelector('[data-push-toggle]');
            button.hidden = state === 'unsupported' || state === 'blocked';
            button.disabled = state === 'busy';
            button.textContent = state === 'on' ? 'Turn off' : 'Turn on';
            button.className = 'btn btn-sm ' + (state === 'on' ? 'btn-outline-secondary' : 'btn-danger');
            card.dataset.pushState = state;
        });
    }

    if (!supported) {
        render('unsupported');
        return;
    }

    navigator.serviceWorker.ready.then((registration) => {
        function refresh() {
            return registration.pushManager.getSubscription().then((subscription) => {
                if (Notification.permission === 'denied') render('blocked');
                else render(subscription && Notification.permission === 'granted' ? 'on' : 'off');
                return subscription;
            });
        }

        function turnOn() {
            render('busy');
            return Notification.requestPermission()
                .then((permission) => {
                    if (permission !== 'granted') return refresh();
                    return registration.pushManager
                        .subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(config.key) })
                        .then(save)
                        .then(refresh);
                })
                .catch(() => render('failed'));
        }

        function turnOff() {
            render('busy');
            return registration.pushManager.getSubscription()
                .then((subscription) => {
                    if (!subscription) return null;
                    const endpoint = subscription.endpoint;
                    return subscription.unsubscribe().then(() => send('DELETE', config.destroy, { endpoint: endpoint }));
                })
                .then(refresh)
                .catch(() => render('failed'));
        }

        cards.forEach((card) => {
            card.querySelector('[data-push-toggle]').addEventListener('click', () => {
                (card.dataset.pushState === 'on' ? turnOff : turnOn)();
            });
        });

        refresh().then((subscription) => {
            // Link a browser that already has push on to this login (once per session).
            if (subscription && Notification.permission === 'granted' && config.synced !== '1') {
                save(subscription).catch(() => {});
            }
        });
    });
})();
