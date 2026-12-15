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
    const pushButton = document.getElementById('veyora-push-optin');
    const emailButton = document.getElementById('veyora-email-optin');

    if (pushButton) {
        pushButton.addEventListener('click', async () => {
            const originalLabel = 'Turn on notifications';
            pushButton.disabled = true;
            pushButton.textContent = 'Opening permission…';
            try {
                if (!window.OneSignalDeferred) throw new Error('Notification service is not available yet. Refresh the page and try again.');
                window.OneSignalDeferred.push(async (OneSignal) => {
                    try {
                        await OneSignal.Notifications.requestPermission();
                        const permission = window.Notification?.permission;
                        if (permission === 'granted') {
                            pushButton.textContent = 'Notifications enabled';
                        } else if (permission === 'denied') {
                            pushButton.textContent = 'Allow notifications in browser settings';
                        } else {
                            pushButton.textContent = originalLabel;
                            pushButton.disabled = false;
                        }
                    } catch (error) {
                        console.error('Veyora notification opt-in failed:', error);
                        pushButton.textContent = 'Try notifications again';
                        pushButton.disabled = false;
                    }
                });
            } catch (error) {
                console.error('Veyora notification setup failed:', error);
                pushButton.textContent = 'Try notifications again';
                pushButton.disabled = false;
            }
        });
    }

    if (emailButton) {
        emailButton.addEventListener('click', async () => {
            if (!window.OneSignalDeferred) return;
            window.OneSignalDeferred.push(async (OneSignal) => {
                const email = emailButton.dataset.email;
                if (!email) return;
                try {
                    await OneSignal.User.addEmail(email);
                    emailButton.textContent = 'Email updates enabled';
                    emailButton.disabled = true;
                } catch (error) {
                    console.error('Veyora email opt-in failed:', error);
                    emailButton.textContent = 'Try email updates again';
                }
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
