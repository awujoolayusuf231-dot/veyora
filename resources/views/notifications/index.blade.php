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
        <button type="button" id="veyora-email-enable" class="nc-secondary-button" data-email="{{ session('supabase.user.email') }}">Connect email</button>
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
@endsection
