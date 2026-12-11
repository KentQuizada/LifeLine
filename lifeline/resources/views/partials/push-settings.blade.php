{{--
    DEC-029: turn phone push notifications on or off for this browser. public/js/push.js fills in the
    status and the button; without JavaScript or push support the card says so. Hidden while push is
    not set up on the server (no key pair).
--}}
@if (\App\Support\WebPushSender::configured() && auth()->user()->role !== 'admin')
    <div class="card shadow-sm mb-3" data-push-settings>
        <div class="card-body py-3">
            <div class="d-flex align-items-start gap-3">
                <i class="bi bi-phone-vibrate fs-4 text-danger" aria-hidden="true"></i>
                <div class="flex-grow-1">
                    <div class="fw-semibold">Phone notifications</div>
                    <p class="small text-secondary mb-2" data-push-status role="status" aria-live="polite">
                        Get alerts on this phone or computer even when LifeLine is closed.
                    </p>
                    @unless (auth()->user()->notifications_enabled)
                        <p class="small text-warning-emphasis mb-2">
                            Notifications are off in <a href="{{ route('profile.edit') }}#notifications">your profile</a>,
                            so this device gets alerts in the app only.
                        </p>
                    @endunless
                    <button type="button" class="btn btn-sm btn-danger" data-push-toggle hidden>Turn on</button>
                </div>
            </div>
        </div>
    </div>
@endif
