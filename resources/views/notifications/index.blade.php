@extends('layout')
@section('title','Notifications — Veyora Market')
@section('content')
<section class="nc-hero">
    <div class="nc-hero-copy">
        <p class="nc-kicker">YOUR VEYORA / NOTIFICATION CENTRE</p>
        <h1>Everything important.<br><em>Right when it happens.</em></h1>
        <p>Stay on top of orders, payments, deliveries and activity from your Veyora account.</p>
    </div>
    <div class="nc-hero-summary">
        <div><strong>{{ count($notifications) }}</strong><span>Recent updates</span></div>
        <div><strong>{{ count(array_filter($notifications, fn($n)=>empty($n['is_read']))) }}</strong><span>Unread</span></div>
    </div>
</section>
@if(session('status'))<div class="nc-alert nc-alert-success" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="nc-alert nc-alert-error" role="alert">{{ $errors->first() }}</div>@endif

<section class="nc-settings-card">
    <div class="nc-section-heading">
        <span class="nc-heading-icon">⚙</span>
        <div><p class="nc-kicker">PREFERENCES</p><h2>Choose how we reach you</h2><p>Manage the alerts you receive from Veyora.</p></div>
    </div>
    <form method="POST" action="{{ route('notifications.preferences') }}" id="veyora-notification-preferences" data-email-linked="{{ !empty($preferences['email_enabled']) ? 'true' : 'false' }}" class="nc-preferences-form">
        @csrf
        <label class="nc-setting-row">
            <span class="nc-setting-symbol">✉</span>
            <span class="nc-setting-copy"><strong>Email notifications</strong><small>Order, payment and account updates sent to {{ session('supabase.user.email') }}.</small></span>
            <span class="nc-switch"><input type="checkbox" name="email_enabled" value="1" @checked($preferences['email_enabled'] ?? false)><i></i></span>
        </label>
        <label class="nc-setting-row">
            <span class="nc-setting-symbol">♧</span>
            <span class="nc-setting-copy"><strong>Browser notifications</strong><small>Get alerts on this device when Veyora is not open.</small></span>
            <span class="nc-switch"><input type="checkbox" name="push_enabled" value="1" @checked($preferences['push_enabled'] ?? false)><i></i></span>
        </label>
        <label class="nc-setting-row">
            <span class="nc-setting-symbol">✳</span>
            <span class="nc-setting-copy"><strong>News and offers</strong><small>Optional product news, new arrivals and marketplace offers.</small></span>
            <span class="nc-switch"><input type="checkbox" name="marketing_email_enabled" value="1" @checked($preferences['marketing_email_enabled'] ?? false)><i></i></span>
        </label>
        <div class="nc-form-footer">
            <p>Essential transactional alerts remain available in your Veyora inbox.</p>
            <button class="nc-primary-button" type="submit">Save preferences <span>↗</span></button>
        </div>
    </form>
    <div class="nc-channel-actions">
        <button type="button" id="veyora-push-enable" class="nc-secondary-button">Enable browser alerts</button>
        <button type="button" id="veyora-email-enable" class="nc-secondary-button" data-email="{{ session('supabase.user.email') }}" data-email-verified="{{ (session('supabase.user.email_confirmed_at') || session('supabase.user.confirmed_at')) ? 'true' : 'false' }}">Connect email</button>
    </div>
    <div class="nc-test-panel">
        <div><strong>Try a test notification</strong><p>Check that your inbox and enabled delivery channels are responding.</p></div>
        <button type="button" id="veyora-test-notification" data-url="{{ route('notifications.test') }}">Send test</button>
    </div>
    <p class="nc-live-status" id="veyora-push-status" role="status" aria-live="polite"></p>
    <p class="nc-live-status" id="veyora-test-result" role="status" aria-live="polite"></p>
</section>

<section class="nc-inbox-card">
    <div class="nc-inbox-heading">
        <div><p class="nc-kicker">YOUR ACTIVITY</p><h2>Notification inbox</h2><p>Updates from your orders and account, all in one place.</p></div>
        <form method="POST" action="{{ route('notifications.read-all') }}">@csrf<button class="nc-mark-all" type="submit">Mark all as read</button></form>
    </div>
    <div class="nc-filter-bar" role="group" aria-label="Filter notifications">
        <button type="button" class="nc-filter active" data-notification-filter="all" aria-pressed="true">All updates</button>
        <button type="button" class="nc-filter" data-notification-filter="unread" aria-pressed="false">Unread</button>
        <span>{{ count(array_filter($notifications, fn($n)=>empty($n['is_read']))) }} unread</span>
    </div>
    <div class="nc-notification-list">
    @forelse($notifications as $notification)
        <article class="nc-notification-item {{ $notification['is_read'] ? 'is-read' : 'is-unread' }}" data-notification-item data-read="{{ $notification['is_read'] ? 'true' : 'false' }}">
            <span class="nc-notification-icon nc-icon-{{ $notification['type'] ?? 'general' }}">{{ match($notification['type'] ?? 'general') { 'payment'=>'₦', 'shipping'=>'↗', 'order'=>'▣', 'refund'=>'↩', 'supplier'=>'◇', default=>'✳' } }}</span>
            <div class="nc-notification-body">
                <div class="nc-notification-title"><strong>{{ $notification['title'] }}</strong><time>{{ \Illuminate\Support\Carbon::parse($notification['created_at'])->diffForHumans() }}</time></div>
                <p>{{ $notification['message'] }}</p>
                <div class="nc-item-actions">
                    @if(!empty($notification['action_url']))<a href="{{ $notification['action_url'] }}">View details ↗</a>@endif
                    @unless($notification['is_read'])<form method="POST" action="{{ route('notifications.read',$notification['id']) }}">@csrf<button type="submit">Mark as read</button></form>@endunless
                </div>
            </div>
            @unless($notification['is_read'])<span class="nc-unread-dot" aria-label="Unread"></span>@endunless
        </article>
    @empty
        <div class="nc-empty-state"><span>✳</span><h3>You're all caught up.</h3><p>When something happens with your orders or account, you'll find the update here.</p><small>Use “Send test” above to check your notification setup.</small></div>
    @endforelse
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('veyora-notification-preferences');
    const pushButton = document.getElementById('veyora-push-enable');
    const emailButton = document.getElementById('veyora-email-enable');
    const testButton = document.getElementById('veyora-test-notification');
    const pushStatus = document.getElementById('veyora-push-status');
    const testResult = document.getElementById('veyora-test-result');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const emailInput = form?.querySelector('input[name="email_enabled"]');
    const pushInput = form?.querySelector('input[name="push_enabled"]');
    const email = emailButton?.dataset.email || '';

    const say = (node, message) => { if (node) node.textContent = message; };
    const waitForOneSignal = async () => {
        for (let attempt = 0; attempt < 100; attempt++) {
            if (window.veyoraOneSignalInitialized && window.veyoraOneSignal) return window.veyoraOneSignal;
            if (window.veyoraOneSignalLoadFailed) throw new Error('The OneSignal service could not load. Refresh and try again.');
            await new Promise(resolve => window.setTimeout(resolve, 100));
        }
        throw new Error('Veyora notifications are still loading. Refresh the page and try again.');
    };
    const savePushPermission = async () => {
        const response = await fetch(@json(route('notifications.push-permission')), {
            method:'POST', credentials:'same-origin',
            headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},
            body:JSON.stringify({granted:true})
        });
        if (!response.ok) throw new Error('Browser permission could not be saved. Please refresh and try again.');
    };
    const savePreferences = () => {
        if (form?.requestSubmit) form.requestSubmit();
        else form?.submit();
    };

    pushButton?.addEventListener('click', async () => {
        pushButton.disabled = true;
        try {
            if (!window.isSecureContext || !('Notification' in window)) throw new Error('Browser notifications require a supported browser and a secure HTTPS connection.');
            if (Notification.permission === 'denied') throw new Error('Notifications are blocked for this site. Allow them in your browser site settings, then refresh.');
            // Keep the permission request directly inside the click activation.
            const OneSignal = window.veyoraOneSignal;
            if (!window.veyoraOneSignalInitialized || !OneSignal) throw new Error('Veyora notifications are still loading. Wait a moment and tap Enable browser alerts again.');
            if (Notification.permission !== 'granted') await OneSignal.Notifications.requestPermission();
            if (Notification.permission !== 'granted') throw new Error('Browser permission was not granted. You can try again when ready.');
            await OneSignal.User.PushSubscription.optIn();
            if (OneSignal.User.PushSubscription.optedIn !== true) throw new Error('The browser allowed notifications, but the Veyora push subscription is not active yet. Try again.');
            await savePushPermission();
            if (pushInput) pushInput.checked = true;
            say(pushStatus, 'Browser permission is enabled and this device is subscribed. Saving your Veyora preferences…');
            savePreferences();
        } catch (error) {
            console.error('Veyora push setup failed:', error);
            say(pushStatus, error.message || 'We could not enable browser notifications. Please try again.');
        } finally {
            pushButton.disabled = false;
        }
    });

    emailButton?.addEventListener('click', async () => {
        emailButton.disabled = true;
        try {
            if (!email) throw new Error('There is no email address on your Veyora account.');
            if (emailButton.dataset.emailVerified !== 'true') throw new Error('Verify your Veyora account email before connecting email notifications.');
            const OneSignal = await waitForOneSignal();
            await OneSignal.login(@json((string) session('supabase.user.id')));
            OneSignal.User.addEmail(email);
            if (emailInput) emailInput.checked = true;
            say(pushStatus, 'Your verified email address has been connected to Veyora notifications. Saving preferences…');
            savePreferences();
        } catch (error) {
            console.error('Veyora email setup failed:', error);
            say(pushStatus, error.message || 'We could not connect your email. Please try again.');
        } finally {
            emailButton.disabled = false;
        }
    });

    form?.addEventListener('submit', async (event) => {
        if (form.dataset.submitting === 'true') return;
        event.preventDefault();
        try {
            const OneSignal = await waitForOneSignal();
            if (emailInput?.checked && email) {
                await OneSignal.login(@json((string) session('supabase.user.id')));
                OneSignal.User.addEmail(email);
            }
            if (pushInput?.checked) {
                if (Notification.permission !== 'granted') throw new Error('Enable browser permission using the “Enable browser alerts” button before saving push notifications.');
                await OneSignal.User.PushSubscription.optIn();
                if (OneSignal.User.PushSubscription.optedIn !== true) throw new Error('This device is not subscribed to Veyora browser alerts yet.');
                await savePushPermission();
            }
            form.dataset.submitting = 'true';
            HTMLFormElement.prototype.submit.call(form);
        } catch (error) {
            say(pushStatus, error.message || 'We could not save your notification preferences.');
        }
    });

    testButton?.addEventListener('click', async () => {
        testButton.disabled = true;
        say(testResult, 'Sending a test notification…');
        try {
            const response = await fetch(testButton.dataset.url, {
                method:'POST', credentials:'same-origin',
                headers:{'Accept':'application/json','X-CSRF-TOKEN':csrf}
            });
            const result = await response.json();
            const channels = result.channels || {};
            say(testResult, [
                result.message || 'Test completed.',
                'In-app: ' + (channels.in_app ? 'working' : 'not delivered'),
                'Browser push: ' + (channels.push === true ? 'sent' : channels.push === false ? 'not sent — check browser subscription and OneSignal setup' : 'not enabled'),
                'Email: ' + (channels.email === true ? 'sent' : channels.email === false ? 'not sent — check OneSignal email setup and sender verification' : 'not enabled')
            ].join(' · '));
        } catch (error) {
            say(testResult, 'The test could not be completed. Refresh the page and try again.');
        } finally {
            testButton.disabled = false;
        }
    });
});
</script>

@endsection
