// DEC-032 "Share this request": opens the phone's share sheet (Messenger, Facebook, SMS...) with the blood
// type, hospital and public tracking link. Where the browser has no share sheet, the text is copied instead.
// The text comes from data attributes the server filled; the patient's name is never in it.
(function () {
    const box = document.querySelector('[data-share-request]');
    if (!box) return;

    const button = box.querySelector('button');
    const status = box.querySelector('[data-share-status]');
    const { title, text, url } = box.dataset;

    function copied(ok) {
        status.textContent = ok
            ? 'Copied. Paste it in Messenger, Facebook or a text message.'
            : 'Copy this and share it: ' + text + ' ' + url;
    }

    button.addEventListener('click', () => {
        if (navigator.share) {
            navigator.share({ title, text, url }).catch(() => {}); // closing the share sheet is not an error
            return;
        }
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text + ' ' + url).then(() => copied(true), () => copied(false));
            return;
        }
        copied(false);
    });
})();
