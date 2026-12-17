<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('marketplace.name').' — '.config('marketplace.tagline'))</title>
    <meta name="description" content="Discover products from Nigeria and across the world with Veyora Market.">
    <meta name="theme-color" content="#073b2b">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Veyora">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}?v=20261216c">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}?v=20261216c">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}?v=20261216c">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}?v=20261216c">
    <link rel="shortcut icon" type="image/x-icon" href="{{ asset('favicon.ico') }}?v=20261216c">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}?v=20261216c">
    @vite(['resources/css/app.css','resources/js/app.js'])
    <style>
.mobile-logout-form{display:inline-flex!important;align-items:center;margin:0}
.mobile-logout-form .mobile-signin{display:inline-flex;align-items:center;justify-content:center;min-height:34px;padding:8px 11px;border:1px solid #cbd8ca;border-radius:999px;background:#e8eee6;color:#073b2b;font-size:10px;font-weight:900;white-space:nowrap}
@media(max-width:767px){.mobile-header-actions{gap:10px;min-width:0}}
</style>
    @if(config('onesignal.app_id') && !in_array(request()->getHost(), ['localhost', '127.0.0.1', '::1'], true))
        <script src="https://cdn.onesignal.com/sdks/web/v16/OneSignalSDK.page.js" defer onerror="window.veyoraOneSignalLoadFailed=true"></script>
        <script>
            window.OneSignalDeferred = window.OneSignalDeferred || [];
            window.veyoraOneSignalInitialized = false;
            window.OneSignalDeferred.push(async function (OneSignal) {
                try {
                    await OneSignal.init({
                        appId: @json(config('onesignal.app_id')),
                        safari_web_id: @json(config('onesignal.safari_web_id')),
                        serviceWorkerPath: '/OneSignalSDKWorker.js',
                        serviceWorkerParam: { scope: '/' }
                    });
                    window.veyoraOneSignal = OneSignal;
                    @if(session()->has('supabase.user.id'))
                        await OneSignal.login(@json((string) session('supabase.user.id')));
                    @endif
                    window.veyoraOneSignalInitialized = true;
                    window.dispatchEvent(new Event('veyora:onesignal-ready'));
                } catch (error) {
                    window.veyoraOneSignalInitialized = false;
                    window.veyoraOneSignalLoadFailed = true;
                    console.error('Veyora notification service could not initialize:', error);
                }
            });
        </script>
    @endif
    <style id="veyora-launch-critical">
        html.veyora-splash-active,html.veyora-splash-active body{overflow:hidden!important}
        html.veyora-splash-active body>*:not(#veyora-splash){visibility:hidden!important}
        html.veyora-splash-active #veyora-splash{visibility:visible!important;opacity:1!important;pointer-events:auto!important}
        html.veyora-splash-active #veyora-splash *{visibility:visible}
    </style>
    <script>
        (function(){
            var show=true;
            try { show=!sessionStorage.getItem('veyora:launch:seen'); if(show) sessionStorage.setItem('veyora:launch:seen','1'); }
            catch(e) { show=true; }
            if(show) document.documentElement.classList.add('veyora-splash-active');
        })();
    </script>
</head>
<body class="veyora-body min-h-screen antialiased">
<div class="veyora-splash" id="veyora-splash" aria-hidden="true">
    <div class="veyora-splash-glow"></div>
    <div class="veyora-splash-content">
        <div class="veyora-splash-mark"><span>V</span><i></i></div>
        <p class="veyora-splash-overline">WELCOME TO A BIGGER WORLD OF FINDS</p>
        <h1>VEYORA<span>MARKET</span></h1>
        <p class="veyora-splash-tagline">SHOP LOCAL. <b>DISCOVER GLOBAL.</b></p>
        <div class="veyora-splash-loader"><span></span></div>
        <small>YOUR NEXT GREAT FIND STARTS HERE</small>
    </div>
    <div class="veyora-splash-index">V / M <span>EST. FOR DISCOVERY</span></div>
</div>
<div class="veyora-navigation-progress" id="veyora-navigation-progress" aria-hidden="true"><span></span></div>
@php($role = session('supabase.profile.role'))
@php($notificationUnread = (int) session('notification_unread_count', 0))
<div class="announcement-bar"><div class="announcement-inner"><span><i class="announcement-dot"></i> A world of good finds, in one place</span><a href="https://wa.me/{{ config('marketplace.whatsapp') }}" target="_blank" rel="noopener">Need help? Chat with us <b>↗</b></a></div></div>
<header class="desktop-header">
    <div class="desktop-header-main">
        <a href="{{ route('home') }}" class="brand-link" aria-label="Veyora Market home"><img src="{{ asset('images/veyora-market-logo.png') }}" alt="Veyora Market"></a>
        <form action="{{ route('products.index') }}" method="GET" class="desktop-search"><span class="search-icon">⌕</span><input name="q" value="{{ request('q') }}" placeholder="Search products, categories and finds"><button>Search <span>↗</span></button></form>
        <div class="desktop-actions">
            @if(session()->has('supabase.user.id'))
                @include('notifications.dropdown', ['idSuffix' => 'desktop', 'unreadCount' => $notificationUnread])
            @endif
            <a href="{{ route('cart.index') }}" class="header-icon-link" aria-label="Shopping cart"><span class="header-icon">♧</span><span>Cart</span><b>{{ array_sum(array_column(session('cart', []), 'quantity')) }}</b></a>
            @if(session()->has('supabase.user.id'))
                <a href="{{ $role==='admin' ? route('admin.dashboard') : ($role==='supplier' ? route('supplier.dashboard') : route('account')) }}" class="account-link"><span class="account-avatar">{{ strtoupper(substr(session('supabase.profile.full_name') ?: session('supabase.user.email'),0,1)) }}</span><span><small>Welcome back</small><strong>{{ Str::limit(session('supabase.profile.full_name') ?: 'My account', 18) }}</strong></span></a>
                <form method="POST" action="{{ route('logout') }}" class="header-logout-form js-onesignal-logout">@csrf<button type="submit" class="signin-link">Log out</button></form>
            @else
                <a href="{{ route('login') }}" class="signin-link">Sign in</a><a href="{{ route('register') }}" class="join-button">Join Veyora <span>↗</span></a>
            @endif
        </div>
    </div>
    <div class="desktop-nav-row"><nav class="desktop-nav"><a href="{{ route('products.index') }}">Shop all</a><a href="{{ route('products.index',['origin'=>'Nigeria']) }}">Made in Nigeria</a><a href="{{ route('products.index',['origin'=>'international']) }}">Global finds</a><a href="{{ route('products.index') }}#collections">Collections</a>@if(!in_array($role,['supplier','admin']))<a href="{{ route('seller.application') }}">Sell on Veyora</a>@endif</nav><div class="desktop-nav-right"><form method="POST" action="{{ route('market.update') }}" class="inline-flex items-center gap-2">@csrf<label for="veyora-market-country" class="text-xs font-semibold">Display market</label><select id="veyora-market-country" name="country" onchange="this.form.submit()" class="rounded-full border border-slate-200 bg-white px-2 py-1 text-xs">@foreach($veyoraMarketCountries as $code=>$market)<option value="{{ $code }}" @selected($veyoraMarketCountry['code']===$code)>{{ $market['name'] }} ({{ $market['currency'] }})</option>@endforeach</select><span class="text-[10px] text-slate-500">Display currency only · checkout in NGN</span></form>@if(session()->has('supabase') && in_array($role,['supplier','admin']))<a href="{{ route('supplier.dashboard') }}">Supplier hub</a>@endif @if($role==='admin')<a href="{{ route('admin.dashboard') }}">Admin studio</a>@endif <span>SHOP LOCAL. DISCOVER GLOBAL.</span></div></div>
</header>
<header class="mobile-header" role="banner">
    <div class="mobile-topbar">
        <button type="button" class="mobile-menu-trigger" id="veyora-menu-open" aria-label="Open navigation menu" aria-controls="veyora-mobile-drawer" aria-expanded="false">
            <span></span><span></span><span></span>
        </button>
        <a href="{{ route('home') }}" class="mobile-brand" aria-label="Veyora Market home"><img src="{{ asset('images/veyora-market-logo.png') }}" alt="Veyora Market" width="1774" height="887"></a>
        <div class="mobile-header-actions">
            @if(session()->has('supabase.user.id'))
                @include('notifications.dropdown', ['idSuffix' => 'mobile', 'unreadCount' => $notificationUnread])
            @endif
            <a href="{{ route('cart.index') }}" class="mobile-cart-trigger" aria-label="Shopping bag">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 8h14l1 12H4L5 8Z"/><path d="M9 9V6a3 3 0 0 1 6 0v3"/></svg>
                <span>Bag</span><b>{{ array_sum(array_column(session('cart', []), 'quantity')) }}</b>
            </a>
        </div>
    </div>
    <form action="{{ route('products.index') }}" method="GET" class="mobile-search">
        <span aria-hidden="true">⌕</span><input name="q" value="{{ request('q') }}" placeholder="Search products, categories and finds"><button aria-label="Search">↗</button>
    </form>
</header>
<div class="mobile-drawer-backdrop" id="veyora-drawer-backdrop" hidden></div>
<aside class="mobile-drawer" id="veyora-mobile-drawer" aria-label="Veyora navigation" aria-hidden="true" inert>
    <div class="mobile-drawer-head">
        <a href="{{ route('home') }}" class="mobile-drawer-logo"><img src="{{ asset('images/veyora-market-logo.png') }}" alt="Veyora Market"></a>
        <button type="button" id="veyora-menu-close" class="mobile-drawer-close" aria-label="Close navigation menu">×</button>
    </div>
    @if(session()->has('supabase.user.id'))
    <div class="mobile-drawer-account">
        <span class="mobile-drawer-avatar">{{ strtoupper(substr(session('supabase.profile.full_name') ?: session('supabase.user.email'),0,1)) }}</span>
        <span><small>WELCOME BACK</small><strong>{{ session('supabase.profile.full_name') ?: session('supabase.user.email') }}</strong></span>
    </div>
    @else
    <div class="mobile-drawer-account"><span><small>WELCOME TO VEYORA</small><strong>Discover something good.</strong></span></div>
    @endif
    <nav class="mobile-drawer-nav" aria-label="Main menu">
        <a href="{{ route('home') }}"><span>⌂</span> Home</a>
        <a href="{{ route('products.index') }}"><span>⌕</span> Explore products</a>
        <a href="{{ route('products.index',['origin'=>'Nigeria']) }}"><span>✳</span> Made in Nigeria</a>
        <a href="{{ route('products.index',['origin'=>'international']) }}"><span>◎</span> Global finds</a>
        @if(session()->has('supabase.user.id'))
            <a href="{{ route('notifications.index') }}"><span>♧</span> Notifications <b class="mobile-drawer-count" data-notification-drawer-count @if($notificationUnread < 1) hidden @endif>{{ $notificationUnread > 99 ? '99+' : $notificationUnread }}</b></a>
            <a href="{{ route('account') }}"><span>◉</span> My account</a>
            <a href="{{ route('account') }}#orders"><span>▤</span> My orders</a>
            @if($role==='supplier')<a href="{{ route('supplier.dashboard') }}"><span>▦</span> Seller workspace</a>@endif
            @if($role==='admin')<a href="{{ route('admin.dashboard') }}"><span>▦</span> Admin dashboard</a>@endif
        @else
            <a href="{{ route('login') }}"><span>↗</span> Sign in</a>
            <a href="{{ route('register') }}"><span>＋</span> Create account</a>
        @endif
        <a href="{{ route('cart.index') }}"><span>♧</span> Shopping bag</a>
        @if(!in_array($role,['supplier','admin']))<a href="{{ route('seller.application') }}"><span>◇</span> Sell on Veyora</a>@endif
        <a href="https://wa.me/{{ config('marketplace.whatsapp') }}" target="_blank" rel="noopener"><span>?</span> Help & support</a>
    </nav>
    <div class="mobile-drawer-market">
        <label for="mobile-market-select">Your shopping market</label>
        <form method="POST" action="{{ route('market.update') }}">@csrf
            <select id="mobile-market-select" name="country" onchange="this.form.submit()" aria-label="Choose shopping market">
                @foreach($veyoraMarketCountries as $code=>$market)<option value="{{ $code }}" @selected($veyoraMarketCountry['code']===$code)>{{ $market['name'] }} · {{ $market['currency'] }}</option>@endforeach
            </select>
        </form>
        <p>Prices are displayed in your selected currency. Checkout and Paystack payments remain in NGN.</p>
    </div>
    @if(session()->has('supabase.user.id'))
    <form method="POST" action="{{ route('logout') }}" class="mobile-drawer-logout js-onesignal-logout">@csrf<button type="submit">Log out <span>↗</span></button></form>
    @endif
</aside>
<main class="page-shell">
    @if(session('status'))<div class="flash-success"><span>✓</span>{{ session('status') }}</div>@endif
    @if($errors->any())<div class="flash-error"><span>!</span>{{ $errors->first() }}</div>@endif
    @yield('content')
</main>
<footer class="desktop-footer"><div class="footer-main"><div class="footer-brand"><img src="{{ asset('images/veyora-market-logo.png') }}" alt="Veyora Market"><p>Good finds, from closer to home and further afield.</p></div><div><small>EXPLORE</small><a href="{{ route('products.index') }}">Shop all products</a><a href="{{ route('products.index',['origin'=>'Nigeria']) }}">Made in Nigeria</a><a href="{{ route('products.index',['origin'=>'international']) }}">International finds</a></div><div><small>YOUR VEYORA</small><a href="{{ route('account') }}">My account</a><a href="{{ route('cart.index') }}">Shopping cart</a><a href="{{ route('register') }}">Create account</a><a href="{{ route('seller.application') }}">Sell on Veyora</a></div><div><small>WE ARE HERE</small><p>Questions about shopping or an order?</p><a class="footer-whatsapp" href="https://wa.me/{{ config('marketplace.whatsapp') }}" target="_blank" rel="noopener">Talk to our team ↗</a></div></div><div class="footer-bottom"><span>© {{ date('Y') }} {{ config('marketplace.name') }}. All rights reserved.</span><span>{{ config('marketplace.tagline') }}</span></div></footer>
<div id="veyora-notification-status" class="veyora-notification-status" role="status" aria-live="polite" hidden></div>
<nav class="mobile-bottom-nav" aria-label="Mobile navigation"><a href="{{ route('home') }}" class="{{ request()->routeIs('home') ? 'active' : '' }}"><span>⌂</span><small>Home</small></a><a href="{{ route('products.index') }}" class="{{ request()->routeIs('products.*') ? 'active' : '' }}"><span>⌕</span><small>Discover</small></a><a href="{{ route('cart.index') }}" class="{{ request()->routeIs('cart.*') || request()->routeIs('checkout*') ? 'active' : '' }}"><span>♧</span><small>Bag</small></a><a href="{{ session()->has('supabase') ? ($role==='admin' ? route('admin.dashboard') : ($role==='supplier' ? route('supplier.dashboard') : route('account'))) : route('login') }}" class="{{ request()->routeIs('account') || request()->routeIs('supplier.*') || request()->routeIs('admin.*') || request()->routeIs('login') ? 'active' : '' }}"><span>◉</span><small>{{ $role==='admin' ? 'Admin' : ($role==='supplier' ? 'Store' : 'You') }}</small></a></nav>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const splash = document.getElementById('veyora-splash');
    if (splash && document.documentElement.classList.contains('veyora-splash-active')) {
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        window.setTimeout(() => {
            splash.classList.add('is-leaving');
            window.setTimeout(() => {
                splash.remove();
                document.documentElement.classList.remove('veyora-splash-active');
                document.body.style.overflow = '';
            }, reduced ? 0 : 520);
        }, reduced ? 700 : 2300);
    } else if (splash) {
        splash.remove();
    }
    const buttons = document.querySelectorAll('[data-veyora-notifications]');
    const status = document.getElementById('veyora-notification-status');
    let statusTimer = null;
    const showStatus = (message) => {
        if (!status) return;
        status.textContent = message;
        status.hidden = false;
        window.clearTimeout(statusTimer);
        statusTimer = window.setTimeout(() => { status.hidden = true; }, 4500);
    };
    buttons.forEach((button) => {
        if ('Notification' in window && Notification.permission === 'granted') {
            button.setAttribute('aria-pressed', 'true');
            button.title = 'Notifications are allowed';
        }
        button.addEventListener('click', () => {
            if (button.disabled) return;
            if (!('Notification' in window)) return showStatus('This browser does not support web notifications.');
            if (Notification.permission === 'denied') return showStatus('Notifications are blocked. Allow them in your browser site settings, then try again.');
            if (window.veyoraOneSignalLoadFailed) return showStatus('The notification service could not load. Check your connection and refresh the page.');
            if (!window.OneSignalDeferred) return showStatus('Notifications are not ready yet. Refresh the page and try again.');

            const sdk = window.veyoraOneSignal;
            if (!window.veyoraOneSignalInitialized || !sdk) {
                showStatus('Veyora notifications are still loading. Please wait a moment and tap the bell again.');
                return;
            }
            button.disabled = true;
            button.title = 'Requesting notification permission';
            let finished = false;
            const finish = (message, enabled) => {
                if (finished) return;
                finished = true;
                button.disabled = false;
                button.setAttribute('aria-pressed', enabled ? 'true' : 'false');
                button.title = enabled ? 'Notifications are enabled' : 'Enable notifications';
                showStatus(message);
            };
            // Invoke the browser permission request directly from this click handler
            // so the browser's user-activation requirement is preserved.
            try {
                const permissionRequest = Notification.permission === 'granted'
                    ? Promise.resolve(true)
                    : sdk.Notifications.requestPermission();
                Promise.resolve(permissionRequest).then(async () => {
                    if (Notification.permission === 'granted') {
                        await sdk.User.PushSubscription.optIn();
                        for (let attempt = 0; attempt < 50 && sdk.User.PushSubscription.optedIn !== true; attempt++) {
                            await new Promise(resolve => window.setTimeout(resolve, 100));
                        }
                        if (sdk.User.PushSubscription.optedIn !== true) throw new Error('OneSignal did not activate this browser subscription.');
                        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                        const sync = await fetch(@json(route('notifications.push-permission')), {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},
                            body: JSON.stringify({granted:true,opted_in:true})
                        });
                        const result = await sync.json().catch(() => ({}));
                        if (!sync.ok || result.saved !== true) throw new Error('Could not confirm the browser permission and subscription.');
                        finish('This browser is subscribed. Account push preferences are managed in Notification Centre.', true);
                    } else if (Notification.permission === 'denied') finish('Notifications were blocked. Enable them in browser site settings.', false);
                    else finish('No permission was granted. You can try again whenever you are ready.', false);
                }).catch((error) => {
                    console.error('Veyora notification permission failed:', error);
                    finish('We could not enable notifications. Please try again.', false);
                });
                window.setTimeout(() => finish('The browser did not respond. Check site notification settings and try again.', false), 9000);
            } catch (error) {
                console.error('Veyora notification permission failed:', error);
                finish('We could not enable notifications. Please try again.', false);
            }
        });
    });
});
</script>
</body></html>
