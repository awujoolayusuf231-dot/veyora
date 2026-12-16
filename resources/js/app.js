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
