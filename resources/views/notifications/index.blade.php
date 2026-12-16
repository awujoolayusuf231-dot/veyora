@extends('layout')
@section('title','Notifications — Veyora Market')
@section('content')
<section class="workspace-hero">
    <div><p class="eyebrow">YOUR VEYORA / NOTIFICATION CENTRE</p><h1>Your updates,<br><em>all in one place.</em></h1><p>Order progress, payment confirmations and important account activity. Choose how you want to receive alerts.</p></div>
    <a href="{{ session('supabase.profile.role')==='supplier' ? route('supplier.dashboard') : (session('supabase.profile.role')==='admin' ? route('admin.dashboard') : route('account')) }}" class="button-primary">Back to my workspace ↗</a>
</section>
<section class="notification-settings-grid">
    <article class="notification-settings-card">
        <p class="eyebrow">PREFERENCES</p><h2>How should we reach you?</h2>
        <p class="notification-help">Your in-app inbox is always available. Email and browser alerts can be managed independently.</p>
        <form method="POST" action="{{ route('notifications.preferences') }}" id="veyora-notification-preferences" data-email-linked="{{ !empty($preferences['email_enabled']) ? 'true' : 'false' }}">@csrf
            <label class="notification-toggle"><span><strong>Email notifications</strong><small>Order, payment, fulfilment and account updates sent to {{ session('supabase.user.email') }}.</small></span><input type="checkbox" name="email_enabled" value="1" @checked($preferences['email_enabled'] ?? false)></label>
            <label class="notification-toggle"><span><strong>Browser push notifications</strong><small>Alerts on this browser after you grant permission.</small></span><input type="checkbox" name="push_enabled" value="1" @checked($preferences['push_enabled'] ?? false)></label>
            <label class="notification-toggle"><span><strong>Product news and offers</strong><small>Optional marketplace announcements and promotional emails.</small></span><input type="checkbox" name="marketing_email_enabled" value="1" @checked($preferences['marketing_email_enabled'] ?? false)></label>
            <p class="notification-help">Promotional messages are optional. Essential transaction updates remain in your account inbox.</p>
            <button class="button-primary" type="submit">Save preferences <span>↗</span></button>
        </form>
        <div class="notification-browser-status" id="veyora-push-status" role="status" aria-live="polite"></div>
        <div class="notification-actions">
            <button class="notification-secondary" type="button" id="veyora-push-enable">Enable browser alerts</button>
            <button class="notification-secondary" type="button" id="veyora-email-enable" data-email="{{ session('supabase.user.email') }}">Confirm email subscription</button>
        </div>
    </article>
    <article class="notification-settings-card">
        <div class="notification-history-heading"><div><p class="eyebrow">RECENT ACTIVITY</p><h2>Your notifications</h2><p class="notification-help">{{ count($notifications) }} recent updates</p></div><form method="POST" action="{{ route('notifications.read-all') }}">@csrf<button class="notification-text-button" type="submit">Mark all as read</button></form></div>
        @forelse($notifications as $notification)
            <div class="notification-item {{ $notification['is_read'] ? 'is-read' : 'is-unread' }}">
                <span class="notification-item-mark" aria-hidden="true">{{ $notification['is_read'] ? '✓' : '•' }}</span>
                <div><strong>{{ $notification['title'] }}</strong><p>{{ $notification['message'] }}</p><small>{{ \Illuminate\Support\Carbon::parse($notification['created_at'])->diffForHumans() }}</small>
                    <div class="notification-item-actions">
                        @if(!empty($notification['action_url']))<a href="{{ $notification['action_url'] }}">View details ↗</a>@endif
                        @unless($notification['is_read'])<form method="POST" action="{{ route('notifications.read',$notification['id']) }}">@csrf<button type="submit">Mark as read</button></form>@endunless
                    </div>
                </div>
            </div>
        @empty
            <div class="notification-empty"><span>✳</span><h3>You're all caught up.</h3><p>When something needs your attention, it will appear here.</p></div>
        @endforelse
    </article>
</section>
@endsection
