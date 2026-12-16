@extends('layout')
@section('title','Notifications & preferences — Veyora')
@section('content')
<section class="workspace-hero"><div><p class="eyebrow">YOUR VEYORA / ACCOUNT CONTROL</p><h1>Stay in the <em>loop.</em></h1><p>Choose how Veyora reaches you and follow important marketplace updates.</p></div></section>
<section class="notification-settings-grid">
<article class="notification-settings-card">
<p class="eyebrow">HOW WE REACH YOU</p><h2>Notification preferences</h2>
<p class="notification-help">In-app notifications are available in your Veyora account. Email and browser alerts are controlled separately.</p>
<form method="POST" action="{{ route('notifications.preferences') }}" id="veyora-notification-preferences" data-email-linked="{{ !empty($preferences['email_enabled']) ? 'true' : 'false' }}">@csrf
<label class="notification-toggle"><span><strong>Email notifications</strong><small>Order, payment, fulfilment and account updates sent to {{ session('supabase.user.email') }}.</small></span><input type="checkbox" name="email_enabled" value="1" @checked($preferences['email_enabled'] ?? false)></label>
<label class="notification-toggle"><span><strong>Browser push notifications</strong><small>Alerts on this browser after permission is granted.</small></span><input type="checkbox" name="push_enabled" value="1" @checked($preferences['push_enabled'] ?? false)></label>
<label class="notification-toggle"><span><strong>Optional product news</strong><small>Occasional marketplace announcements and promotional emails.</small></span><input type="checkbox" name="marketing_email_enabled" value="1" @checked($preferences['marketing_email_enabled'] ?? false)></label>
<p class="notification-help">Essential account and transaction updates remain in your notification centre. Promotional email is optional.</p>
<button class="button-primary" type="submit">Save preferences ↗</button></form>
<div class="notification-browser-status" id="veyora-push-status" role="status" aria-live="polite"></div>
<button class="notification-secondary" type="button" id="veyora-push-enable">Enable browser notifications</button>
<button class="notification-secondary" type="button" id="veyora-email-enable" data-email="{{ session('supabase.user.email') }}">Confirm email subscription</button>
</article>
<article class="notification-settings-card">
<div class="notification-history-heading"><div><p class="eyebrow">YOUR ACTIVITY</p><h2>Notification centre</h2></div><form method="POST" action="{{ route('notifications.read-all') }}">@csrf<button class="notification-text-button" type="submit">Mark all read</button></form></div>
@forelse($notifications as $notification)
<div class="notification-item {{ $notification['is_read'] ? 'is-read' : 'is-unread' }}"><span class="notification-item-mark">{{ $notification['is_read'] ? '✓' : '•' }}</span><div><strong>{{ $notification['title'] }}</strong><p>{{ $notification['message'] }}</p><small>{{ \Illuminate\Support\Carbon::parse($notification['created_at'])->diffForHumans() }}</small><div class="notification-item-actions">@if(!empty($notification['action_url']))<a href="{{ $notification['action_url'] }}">View details ↗</a>@endif @unless($notification['is_read'])<form method="POST" action="{{ route('notifications.read',$notification['id']) }}">@csrf<button type="submit">Mark read</button></form>@endunless</div></div></div>
@empty<div class="notification-empty"><span>✳</span><h3>You're all caught up.</h3><p>Important marketplace updates will appear here.</p></div>@endforelse
</article></section>
@endsection
