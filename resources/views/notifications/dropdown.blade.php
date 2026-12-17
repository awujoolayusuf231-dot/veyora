<div
    class="notification-menu"
    data-notification-menu
    data-summary-url="{{ route('notifications.summary') }}"
    data-inbox-url="{{ route('notifications.index') }}"
    data-open-url-template="{{ route('notifications.open', ['id' => '__notification_id__']) }}"
    data-csrf-token="{{ csrf_token() }}"
>
    <button
        type="button"
        class="notification-trigger"
        data-notification-trigger
        aria-label="{{ $unreadCount > 0 ? $unreadCount.' unread notifications' : 'Notifications' }}"
        aria-controls="notification-dropdown-{{ $idSuffix }}"
        aria-expanded="false"
        title="Notifications"
    >
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
        <span class="notification-badge" data-notification-count @if($unreadCount < 1) hidden @endif>{{ $unreadCount > 99 ? '99+' : $unreadCount }}</span>
    </button>
    <section
        class="notification-dropdown"
        id="notification-dropdown-{{ $idSuffix }}"
        data-notification-dropdown
        aria-label="Recent notifications"
        hidden
    >
        <div class="notification-dropdown-heading">
            <div><small>YOUR VEYORA</small><strong>Notifications</strong></div>
            <a href="{{ route('notifications.index') }}">View all</a>
        </div>
        <p class="notification-dropdown-state" data-notification-dropdown-state role="status" aria-live="polite">Loading recent notifications…</p>
        <div class="notification-dropdown-items" data-notification-dropdown-items></div>
    </section>
</div>
