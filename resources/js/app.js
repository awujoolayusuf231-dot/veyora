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
            if (!window.OneSignalDeferred) return;
            window.OneSignalDeferred.push(async (OneSignal) => {
                await OneSignal.Notifications.requestPermission();
            });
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
