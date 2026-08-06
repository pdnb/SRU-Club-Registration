// import './echo';

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

function presenceClubId() {
    const fromBody = document.body?.dataset?.clubId;
    if (fromBody) {
        return fromBody;
    }

    const fromPage = document.querySelector('[data-presence-club-id]');
    if (fromPage) {
        return fromPage.getAttribute('data-presence-club-id');
    }

    return document.querySelector('meta[name="presence-club-id"]')?.getAttribute('content') ?? null;
}

function sendPresenceHeartbeat() {
    if (!document.body?.hasAttribute('data-presence')) {
        return;
    }

    if (document.visibilityState === 'hidden') {
        return;
    }

    const payload = {};
    const clubId = presenceClubId();
    if (clubId) {
        payload.club_id = Number(clubId);
    }

    fetch('/presence/heartbeat', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        body: JSON.stringify(payload),
    }).catch(() => {
        // Best-effort presence; ignore network errors.
    });
}

function startPresenceHeartbeat() {
    if (!document.body?.hasAttribute('data-presence')) {
        return;
    }

    sendPresenceHeartbeat();

    window.setInterval(sendPresenceHeartbeat, 20_000);

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            sendPresenceHeartbeat();
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', startPresenceHeartbeat);
} else {
    startPresenceHeartbeat();
}
