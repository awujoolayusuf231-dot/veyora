import './bootstrap';

// Installable PWA shell. The same root-scoped worker also loads OneSignal's web worker.
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/OneSignalSDKWorker.js', { scope: '/' }).catch((error) => {
            console.error('Veyora service worker registration failed:', error);
        });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    const pushButton = document.getElementById('veyora-push-enable');
    const emailButton = document.getElementById('veyora-email-enable');

    if (pushButton) {
        pushButton.addEventListener('click', async () => {
            if (!window.OneSignalDeferred) return;
            window.OneSignalDeferred.push(async (OneSignal) => {
                await OneSignal.Notifications.requestPermission();
                if ('Notification' in window && Notification.permission === 'granted') {
                    const token = document.querySelector('meta[name="csrf-token"]')?.content;
                    await fetch('/notifications/push-permission', {method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':token,'Accept':'application/json'},body:JSON.stringify({granted:true})});
                    const pref = document.querySelector('#veyora-notification-preferences input[name="push_enabled"]');
                    if (pref) pref.checked = true;
                    document.getElementById('veyora-notification-preferences')?.requestSubmit();
                }
            });
        });
    }

    const preferencesForm = document.getElementById('veyora-notification-preferences');
    if (preferencesForm) {
        preferencesForm.addEventListener('submit', async (event) => {
            const emailPreference = preferencesForm.querySelector('input[name="email_enabled"]');
            if (!emailPreference?.checked || preferencesForm.dataset.emailLinked === 'true') return;
            event.preventDefault();
            const email = emailButton?.dataset.email;
            if (!window.OneSignalDeferred || !email) {
                const status = document.getElementById('veyora-push-status');
                if (status) status.textContent = 'Email subscription is not ready. Please refresh and try again.';
                return;
            }
            try {
                await new Promise((resolve, reject) => window.OneSignalDeferred.push(async (OneSignal) => {
                    try { await OneSignal.User.addEmail(email); resolve(); } catch (error) { reject(error); }
                }));
                preferencesForm.dataset.emailLinked = 'true';
                preferencesForm.requestSubmit();
            } catch (error) {
                console.error('Veyora email subscription failed:', error);
                const status = document.getElementById('veyora-push-status');
                if (status) status.textContent = 'Email subscription could not be confirmed. Please try again.';
            }
        });
    }

    if (emailButton) {
        emailButton.addEventListener('click', async () => {
            if (!window.OneSignalDeferred) return;
            window.OneSignalDeferred.push(async (OneSignal) => {
                const email = emailButton.dataset.email;
                if (!email) return;
                await OneSignal.User.addEmail(email);
                emailButton.textContent = 'Email updates enabled';
                const preferencesForm = document.getElementById('veyora-notification-preferences');
                if (preferencesForm) preferencesForm.dataset.emailLinked = 'true';
                const pref = document.querySelector('#veyora-notification-preferences input[name="email_enabled"]');
                if (pref) pref.checked = true;
                document.getElementById('veyora-notification-preferences')?.requestSubmit();
                emailButton.disabled = true;
            });
        });
    }
});

// Native install prompt; browsers decide when installation is available.
let deferredInstallPrompt = null;
const installButton = document.getElementById('veyora-install-app');
if (installButton) {
    installButton.addEventListener('click', async () => {
        if (!deferredInstallPrompt) return;
        deferredInstallPrompt.prompt();
        await deferredInstallPrompt.userChoice;
        deferredInstallPrompt = null;
        installButton.hidden = true;
    });
}
window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredInstallPrompt = event;
    document.documentElement.classList.add('pwa-install-available');
    if (installButton) installButton.hidden = false;
});
window.addEventListener('appinstalled', () => {
    deferredInstallPrompt = null;
    document.documentElement.classList.remove('pwa-install-available');
    if (installButton) installButton.hidden = true;
});


// Clear the OneSignal external identity before Laravel destroys the session.
// If the SDK is unavailable or logout fails, always allow the server logout.
document.querySelectorAll('form.js-onesignal-logout').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.OneSignalDeferred) return;
        event.preventDefault();
        let submitted = false;
        const submitToServer = () => {
            if (submitted) return;
            submitted = true;
            form.submit();
        };
        const fallback = window.setTimeout(submitToServer, 1500);
        window.OneSignalDeferred.push(async (OneSignal) => {
            try {
                await OneSignal.logout();
            } catch (error) {
                console.warn('OneSignal logout did not complete:', error);
            } finally {
                window.clearTimeout(fallback);
                submitToServer();
            }
        });
    });
});


// Send an end-to-end notification test from the signed-in account.
document.addEventListener('DOMContentLoaded', () => {

    const filterButtons = document.querySelectorAll('[data-notification-filter]');
    filterButtons.forEach((filterButton) => {
        filterButton.addEventListener('click', () => {
            const mode = filterButton.dataset.notificationFilter;
            filterButtons.forEach((button) => {
                const active = button === filterButton;
                button.classList.toggle('active', active);
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            document.querySelectorAll('[data-notification-entry]').forEach((entry) => {
                entry.hidden = mode === 'unread' && entry.dataset.read === 'true';
            });
            const inbox = document.querySelector('.notification-inbox-panel');
            const empty = inbox?.querySelector('.notification-filter-empty');
            const visible = [...(inbox?.querySelectorAll('[data-notification-entry]') || [])].some((entry) => !entry.hidden);
            if (!visible && inbox && !empty) {
                const notice = document.createElement('p');
                notice.className = 'notification-filter-empty notification-help';
                notice.textContent = 'You are all caught up. There are no unread notifications.';
                inbox.querySelector('.notification-filter-row')?.after(notice);
            } else if (visible) {
                empty?.remove();
            }
        });
    });

    const button = document.getElementById('veyora-test-notification');
    const output = document.getElementById('veyora-test-result');
    if (!button || !output) return;
    button.addEventListener('click', async () => {
        button.disabled = true;
        button.textContent = 'Sending…';
        output.textContent = 'Sending a test alert to your Veyora inbox and enabled channels…';
        try {
            const response = await fetch(button.dataset.url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'The test notification could not be sent.');
            const channels = result.channels || {};
            const delivered = ['push','email'].filter(channel => channels[channel] === true);
            const failed = ['push','email'].filter(channel => channels[channel] === false);
            let message = '✓ Test notification saved to your Veyora inbox.';
            if (delivered.length) message += ' Provider accepted: ' + delivered.join(' and ') + '.';
            if (failed.length) message += ' Delivery not accepted for: ' + failed.join(' and ') + '. Check permission and channel setup.';
            if (channels.push === null && channels.email === null) message += ' Enable email or browser alerts to test external delivery.';
            output.textContent = message;
            if ('Notification' in window && Notification.permission === 'granted') {
                try { new Notification('Veyora notification test', { body: 'Your browser can display Veyora alerts.', icon: '/images/veyora-market-logo.png' }); } catch (error) { console.warn('Local notification preview unavailable:', error); }
            }
            const inbox = document.querySelector('.notification-inbox-panel');
            const emptyState = inbox?.querySelector('.notification-empty-state');
            emptyState?.remove();
            if (inbox) {
                const entry = document.createElement('article');
                entry.className = 'notification-entry is-unread notification-test-preview-entry';
                entry.dataset.notificationEntry = '';
                entry.dataset.read = 'false';
                entry.innerHTML = '<span class="notification-entry-icon notification-type-general">✳</span><div class="notification-entry-content"><div class="notification-entry-top"><strong>Veyora notification test</strong><time>Just now</time></div><p>Your notification centre is connected. Important order and account updates will appear here.</p><div class="notification-entry-actions"><a href="/notifications">View details ↗</a></div></div><span class="notification-unread-dot" aria-label="Unread"></span>';
                const filterRow = inbox.querySelector('.notification-filter-row');
                filterRow?.after(entry);
            }
            const unread = document.getElementById('notification-unread-total');
            if (unread) {
                const current = Number.parseInt(unread.textContent, 10) || 0;
                unread.textContent = (current + 1) + ' unread';
            }
            if ('Notification' in window && Notification.permission === 'granted') {
                try {
                    new Notification('Veyora notification test', {
                        body: 'Your notification centre is connected. Important order and account updates will appear here.',
                        icon: '/images/veyora-market-logo.png',
                        tag: 'veyora-notification-test'
                    });
                } catch (error) {
                    console.warn('Browser notification preview unavailable:', error);
                }
            }
        } catch (error) {
            console.error('Veyora test notification failed:', error);
            output.textContent = error.message || 'Could not send the test. Please refresh and try again.';
        } finally {
            button.disabled = false;
            button.textContent = 'Send test';
        }
    });
});
