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
    const showDeliveryUnavailable = () => {
        const status = document.getElementById('veyora-push-status');
        if (status) status.textContent = 'External notification delivery is unavailable on this site.';
    };

    if (pushButton) {
        pushButton.addEventListener('click', async () => {
            if (!window.OneSignalDeferred) {
                showDeliveryUnavailable();
                return;
            }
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
                if (status) status.textContent = window.OneSignalDeferred
                    ? 'Email subscription is not ready. Please refresh and try again.'
                    : 'External notification delivery is unavailable on this site.';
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
            if (!window.OneSignalDeferred) {
                showDeliveryUnavailable();
                return;
            }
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
            window.setTimeout(() => window.location.reload(), 1600);
        } catch (error) {
            console.error('Veyora test notification failed:', error);
            output.textContent = error.message || 'Could not send the test. Please refresh and try again.';
        } finally {
            button.disabled = false;
            button.textContent = 'Send test';
        }
    });
});


// Notification inbox: switch between all and unread items.
document.addEventListener('DOMContentLoaded', () => {
    const filters = document.querySelectorAll('[data-notification-filter]');
    const items = document.querySelectorAll('[data-notification-item]');
    if (!filters.length) return;
    filters.forEach((filter) => {
        filter.addEventListener('click', () => {
            const mode = filter.dataset.notificationFilter;
            filters.forEach((button) => {
                const active = button === filter;
                button.classList.toggle('active', active);
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            items.forEach((item) => {
                item.hidden = mode === 'unread' && item.dataset.read === 'true';
            });
        });
    });
});

// Keep the signed-in notification bell current and show a small, destination-aware inbox preview.
document.addEventListener('DOMContentLoaded', () => {
    const menus = [...document.querySelectorAll('[data-notification-menu]')];
    if (!menus.length) return;

    let cachedSummary = null;
    let summaryRequest = null;
    const allowedTypes = new Set(['general', 'order', 'payment', 'shipping', 'refund', 'supplier', 'subscription', 'system', 'message', 'product', 'review', 'account']);

    const updateBadges = (unreadCount) => {
        const count = Math.max(0, Number(unreadCount) || 0);
        menus.forEach((menu) => {
            const badge = menu.querySelector('[data-notification-count]');
            const trigger = menu.querySelector('[data-notification-trigger]');
            if (badge) {
                badge.textContent = count > 99 ? '99+' : String(count);
                badge.hidden = count === 0;
            }
            if (trigger) trigger.setAttribute('aria-label', count ? `${count} unread notifications` : 'Notifications');
        });
        document.querySelectorAll('[data-notification-drawer-count]').forEach((badge) => {
            badge.textContent = count > 99 ? '99+' : String(count);
            badge.hidden = count === 0;
        });
    };

    const setState = (menu, message, kind = 'info', retry = false) => {
        const state = menu.querySelector('[data-notification-dropdown-state]');
        if (!state) return;
        state.replaceChildren(document.createTextNode(message));
        state.className = `notification-dropdown-state is-${kind}`;
        state.hidden = false;
        if (retry) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'notification-dropdown-retry';
            button.textContent = 'Try again';
            button.addEventListener('click', () => loadSummary(menu, true));
            state.append(' ', button);
        }
    };

    const renderNotifications = (menu, notifications) => {
        const state = menu.querySelector('[data-notification-dropdown-state]');
        const list = menu.querySelector('[data-notification-dropdown-items]');
        if (!state || !list) return;
        list.replaceChildren();

        if (!notifications.length) {
            setState(menu, 'No recent notifications. You’re all caught up.', 'empty');
            return;
        }

        state.hidden = true;
        notifications.forEach((notification) => {
            const id = String(notification.id || '');
            const isRead = Boolean(notification.is_read);
            const rawType = String(notification.type || 'general');
            const type = allowedTypes.has(rawType) ? rawType : 'general';
            const template = menu.dataset.openUrlTemplate || '';
            const action = template.replace('__notification_id__', encodeURIComponent(id));
            const article = document.createElement('article');
            article.className = `notification-preview-item${isRead ? '' : ' is-unread'}`;

            const icon = document.createElement('span');
            icon.className = `notification-preview-icon nc-icon-${type}`;
            icon.setAttribute('aria-hidden', 'true');
            icon.textContent = ({ order: '▣', payment: '₦', shipping: '↗', refund: '↩', supplier: '◇', subscription: '↻', message: '✉', product: '◇', review: '★', account: '◉', system: '✳' })[type] || '✳';

            const form = document.createElement('form');
            form.method = 'POST';
            form.action = action;
            form.className = 'notification-preview-form';
            const token = document.createElement('input');
            token.type = 'hidden';
            token.name = '_token';
            token.value = menu.dataset.csrfToken || '';
            form.append(token);

            const button = document.createElement('button');
            button.type = 'submit';
            button.className = 'notification-preview-open';
            button.setAttribute('aria-label', `Open notification: ${String(notification.title || 'Notification')}`);
            const title = document.createElement('strong');
            title.textContent = String(notification.title || 'Veyora update');
            const message = document.createElement('span');
            message.className = 'notification-preview-message';
            message.textContent = String(notification.message || '');
            button.append(title, message);

            const metadata = document.createElement('span');
            metadata.className = 'notification-preview-meta';
            const time = new Date(notification.created_at || '');
            metadata.textContent = Number.isNaN(time.getTime()) ? '' : time.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
            form.append(button);
            article.append(icon, form, metadata);
            list.append(article);
        });
    };

    const loadSummary = async (menu, force = false) => {
        if (!force && cachedSummary) {
            updateBadges(cachedSummary.unread_count);
            renderNotifications(menu, cachedSummary.notifications);
            return cachedSummary;
        }
        if (summaryRequest) {
            try {
                const summary = await summaryRequest;
                renderNotifications(menu, summary.notifications);
                return summary;
            } catch (error) {
                setState(menu, 'Notifications could not be loaded. Check your connection and try again.', 'error', true);
                return null;
            }
        }

        setState(menu, 'Loading recent notifications…', 'loading');
        summaryRequest = (async () => {
            const response = await fetch(menus[0].dataset.summaryUrl, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            });
            const result = await response.json();
            if (!response.ok || !result.success || !Array.isArray(result.notifications)) {
                throw new Error(result.message || 'Notifications could not be loaded.');
            }
            cachedSummary = result;
            updateBadges(result.unread_count);
            return result;
        })();

        try {
            const summary = await summaryRequest;
            renderNotifications(menu, summary.notifications);
            return summary;
        } catch (error) {
            console.warn('Veyora notification preview could not refresh:', error);
            setState(menu, 'Notifications could not be loaded. Check your connection and try again.', 'error', true);
            return null;
        } finally {
            summaryRequest = null;
        }
    };

    const closeMenu = (menu, restoreFocus = false) => {
        const trigger = menu.querySelector('[data-notification-trigger]');
        const dropdown = menu.querySelector('[data-notification-dropdown]');
        if (!trigger || !dropdown) return;
        dropdown.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        if (restoreFocus) trigger.focus();
    };

    menus.forEach((menu) => {
        const trigger = menu.querySelector('[data-notification-trigger]');
        const dropdown = menu.querySelector('[data-notification-dropdown]');
        if (!trigger || !dropdown) return;

        trigger.addEventListener('click', async () => {
            const isOpen = trigger.getAttribute('aria-expanded') === 'true';
            menus.forEach((otherMenu) => closeMenu(otherMenu));
            if (isOpen) return;
            dropdown.hidden = false;
            trigger.setAttribute('aria-expanded', 'true');
            await loadSummary(menu);
        });

        menu.addEventListener('submit', (event) => {
            if (event.target.matches('.notification-preview-form')) closeMenu(menu);
        });
    });

    document.addEventListener('pointerdown', (event) => {
        menus.forEach((menu) => {
            if (!menu.contains(event.target)) closeMenu(menu);
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        const openMenu = menus.find((menu) => menu.querySelector('[data-notification-trigger]')?.getAttribute('aria-expanded') === 'true');
        if (openMenu) closeMenu(openMenu, true);
    });

    const refresh = async () => {
        const menu = menus[0];
        try {
            const summary = await loadSummary(menu, true);
            if (summary) {
                menus.forEach((openMenu) => {
                    if (openMenu.querySelector('[data-notification-trigger]')?.getAttribute('aria-expanded') === 'true') {
                        renderNotifications(openMenu, summary.notifications);
                    }
                });
            } else {
                menus.forEach((openMenu) => {
                    if (openMenu.querySelector('[data-notification-trigger]')?.getAttribute('aria-expanded') === 'true') {
                        setState(openMenu, 'Notifications could not be loaded. Check your connection and try again.', 'error', true);
                    }
                });
            }
        } catch (error) {
            console.warn('Veyora notification count could not refresh:', error);
        }
    };

    refresh();
    window.setInterval(() => {
        if (!document.hidden) refresh();
    }, 30000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) refresh();
    });
});


// Accessible mobile navigation drawer.
document.addEventListener('DOMContentLoaded', () => {
    const drawer = document.getElementById('veyora-mobile-drawer');
    const backdrop = document.getElementById('veyora-drawer-backdrop');
    const openButton = document.getElementById('veyora-menu-open');
    const closeButton = document.getElementById('veyora-menu-close');
    if (!drawer || !backdrop || !openButton || !closeButton) return;

    let previousFocus = null;
    const closeDrawer = () => {
        drawer.classList.remove('is-open');
        drawer.setAttribute('aria-hidden', 'true');
        drawer.setAttribute('inert', '');
        backdrop.hidden = true;
        openButton.setAttribute('aria-expanded', 'false');
        document.body.classList.remove('veyora-drawer-open');
        if (previousFocus && typeof previousFocus.focus === 'function') previousFocus.focus();
    };
    const openDrawer = () => {
        previousFocus = document.activeElement;
        backdrop.hidden = false;
        drawer.removeAttribute('inert');
        drawer.setAttribute('aria-hidden', 'false');
        openButton.setAttribute('aria-expanded', 'true');
        document.body.classList.add('veyora-drawer-open');
        requestAnimationFrame(() => {
            drawer.classList.add('is-open');
            closeButton.focus();
        });
    };

    openButton.addEventListener('click', () => {
        if (openButton.getAttribute('aria-expanded') === 'true') closeDrawer();
        else openDrawer();
    });
    closeButton.addEventListener('click', closeDrawer);
    backdrop.addEventListener('click', closeDrawer);
    drawer.querySelectorAll('a').forEach((link) => link.addEventListener('click', closeDrawer));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && drawer.classList.contains('is-open')) closeDrawer();
        if (event.key === 'Tab' && drawer.classList.contains('is-open')) {
            const focusable = [...drawer.querySelectorAll('a[href],button:not([disabled]),select,input')].filter(el => !el.hasAttribute('disabled'));
            if (!focusable.length) return;
            const first = focusable[0], last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    });
});
