import '../css/veyora-interactions.css';

const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

document.addEventListener('DOMContentLoaded', () => {
    // Show the brand welcome once per browser tab/session, including PWA launches.
    const splash = document.getElementById('veyora-splash');
    let shouldShowSplash = false;
    try {
        shouldShowSplash = !sessionStorage.getItem('veyora:splash:seen');
        if (shouldShowSplash) sessionStorage.setItem('veyora:splash:seen', '1');
    } catch (_) {
        shouldShowSplash = false;
    }

    if (splash && shouldShowSplash) {
        document.documentElement.classList.add('veyora-splash-active');
        splash.setAttribute('aria-hidden', 'false');
        window.setTimeout(() => {
            splash.classList.add('is-leaving');
            window.setTimeout(() => {
                splash.remove();
                document.documentElement.classList.remove('veyora-splash-active');
            }, reducedMotion ? 0 : 480);
        }, reducedMotion ? 500 : 1850);
    } else if (splash) {
        splash.remove();
    }

    const progress = document.getElementById('veyora-navigation-progress');
    let navigationStarted = false;
    const startNavigation = () => {
        if (!progress || navigationStarted) return;
        navigationStarted = true;
        progress.classList.add('is-active');
    };

    const ignoredLink = (link, event) => {
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return true;
        if (link.hasAttribute('download') || link.target && link.target !== '_self' || link.hasAttribute('data-no-loading')) return true;
        const href = link.getAttribute('href');
        if (!href || href.startsWith('#') || href.startsWith('mailto:') || href.startsWith('tel:') || href.startsWith('javascript:')) return true;
        let destination;
        try { destination = new URL(link.href, window.location.href); } catch (_) { return true; }
        if (destination.origin !== window.location.origin) return true;
        if (destination.pathname === window.location.pathname && destination.search === window.location.search && destination.hash) return true;
        return false;
    };

    document.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (!link || ignoredLink(link, event)) return;
        link.classList.add('veyora-link-loading');
        link.setAttribute('aria-busy', 'true');
        startNavigation();
    }, true);

    const excludedButtons = [
        '#veyora-menu-open', '#veyora-menu-close', '[data-notification-trigger]',
        '[data-notification-filter]', '[data-veyora-no-loading]', '[aria-pressed]',
        '[role="switch"]', '[data-bs-toggle]', '[data-toggle]', '[data-accordion-trigger]'
    ].join(',');

    document.addEventListener('click', (event) => {
        const button = event.target.closest('button');
        if (!button || button.type === 'submit' || button.type === 'reset' || button.matches(excludedButtons) || button.disabled) return;
        if (button.closest('form') && button.type !== 'button') return;
        if (button.dataset.loadingActive === 'true') {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }
        // Local UI controls (drawer, filters, tabs and toggles) are intentionally excluded above.
        button.dataset.loadingActive = 'true';
        button.classList.add('veyora-button-loading');
        button.setAttribute('aria-busy', 'true');
        button.dataset.originalLabel = button.textContent.trim();
        button.textContent = button.dataset.loadingText || 'Working…';
        button.disabled = true;
        const reset = () => {
            if (!button.isConnected) return;
            button.disabled = false;
            button.classList.remove('veyora-button-loading');
            button.removeAttribute('aria-busy');
            delete button.dataset.loadingActive;
            if (button.dataset.originalLabel) button.textContent = button.dataset.originalLabel;
            delete button.dataset.originalLabel;
        };
        // A normal button action should finish quickly; async actions can opt into a longer
        // lifecycle by setting data-veyora-async and calling window.veyoraFinishLoading(button).
        if (!button.hasAttribute('data-veyora-async')) window.setTimeout(reset, 1400);
        else button._veyoraResetLoading = reset;
    }, false);

    window.veyoraFinishLoading = (button) => {
        if (button && typeof button._veyoraResetLoading === 'function') {
            button._veyoraResetLoading();
            delete button._veyoraResetLoading;
        }
    };

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-no-loading')) return;
        if (form.dataset.veyoraSubmitting === 'true') {
            event.preventDefault();
            return;
        }
        form.dataset.veyoraSubmitting = 'true';
        const submitter = event.submitter || form.querySelector('button[type="submit"],button:not([type]),input[type="submit"]');
        if (submitter && !submitter.disabled) {
            submitter.dataset.originalHtml = submitter.innerHTML;
            submitter.classList.add('veyora-button-loading');
            submitter.setAttribute('aria-busy', 'true');
            submitter.setAttribute('aria-disabled', 'true');
            const label = submitter.dataset.loadingText || 'Processing…';
            submitter.innerHTML = '<span class="veyora-inline-spinner" aria-hidden="true"></span><span>' + label + '</span>';
        }
    }, true);

    window.addEventListener('pageshow', () => {
        navigationStarted = false;
        progress?.classList.remove('is-active');
        document.querySelectorAll('.veyora-link-loading').forEach((link) => {
            link.classList.remove('veyora-link-loading');
            link.removeAttribute('aria-busy');
        });
        document.querySelectorAll('form[data-veyora-submitting="true"]').forEach((form) => {
            delete form.dataset.veyoraSubmitting;
            const button = form.querySelector('button.veyora-button-loading');
            if (button) {
                button.classList.remove('veyora-button-loading');
                button.removeAttribute('aria-busy');
                button.removeAttribute('aria-disabled');
                if (button.dataset.originalHtml) button.innerHTML = button.dataset.originalHtml;
                delete button.dataset.originalHtml;
            }
        });
    });
});
