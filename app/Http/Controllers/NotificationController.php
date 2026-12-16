<?php

namespace App\Http\Controllers;

use App\Services\NotificationService;
use App\Services\SupabaseData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class NotificationController extends Controller
{
    private const PAGE_SIZE = 20;

    private const RECENT_LIMIT = 5;

    private function userId(): string
    {
        return (string) session('supabase.user.id');
    }

    private function token(): string
    {
        return (string) session('supabase.access_token');
    }

    private function userQuery(): array
    {
        return [
            'select' => 'id,title,message,type,action_url,is_read,created_at',
            'user_id' => 'eq.'.$this->userId(),
        ];
    }

    public function index(Request $request, SupabaseData $db): View
    {
        $validated = $request->validate([
            'filter' => 'nullable|in:all,unread,read',
            'page' => 'nullable|integer|min:1',
        ]);
        $filter = $validated['filter'] ?? 'all';
        $page = (int) ($validated['page'] ?? 1);
        $query = $this->userQuery() + [
            'order' => 'created_at.desc',
            'limit' => self::PAGE_SIZE + 1,
            'offset' => ($page - 1) * self::PAGE_SIZE,
        ];

        if ($filter === 'unread') {
            $query['is_read'] = 'eq.false';
        } elseif ($filter === 'read') {
            $query['is_read'] = 'eq.true';
        }

        $notifications = [];
        $totalCount = 0;
        $unreadCount = 0;
        $readCount = 0;
        $hasMore = false;
        $loadError = null;

        try {
            $rows = $db->select('user_notifications', $query, $this->token());
            $hasMore = count($rows) > self::PAGE_SIZE;
            $notifications = array_slice($rows, 0, self::PAGE_SIZE);
            $totalCount = $db->count('user_notifications', $this->userQuery(), $this->token());
            $unreadCount = $db->count(
                'user_notifications',
                $this->userQuery() + ['is_read' => 'eq.false'],
                $this->token()
            );
            $readCount = max(0, $totalCount - $unreadCount);
            session(['notification_unread_count' => $unreadCount]);
        } catch (RuntimeException $exception) {
            report($exception);
            $loadError = 'We could not load your notifications. Please try again.';
        }

        $preferences = [
            'email_enabled' => false,
            'push_enabled' => false,
            'marketing_email_enabled' => false,
        ];
        $preferencesError = null;

        try {
            $rows = $db->select(
                'user_notification_preferences',
                [
                    'select' => 'email_enabled,push_enabled,marketing_email_enabled',
                    'user_id' => 'eq.'.$this->userId(),
                    'limit' => 1,
                ],
                $this->token()
            );
            $preferences = $rows[0] ?? $preferences;
        } catch (RuntimeException $exception) {
            report($exception);
            $preferencesError = 'Notification preferences could not be loaded.';
        }

        return view('notifications.index', compact(
            'notifications',
            'preferences',
            'filter',
            'page',
            'totalCount',
            'unreadCount',
            'readCount',
            'hasMore',
            'loadError',
            'preferencesError'
        ));
    }

    public function summary(SupabaseData $db): JsonResponse
    {
        try {
            $notifications = $db->select(
                'user_notifications',
                $this->userQuery() + [
                    'order' => 'created_at.desc',
                    'limit' => self::RECENT_LIMIT,
                ],
                $this->token()
            );
            $unreadCount = $db->count(
                'user_notifications',
                $this->userQuery() + ['is_read' => 'eq.false'],
                $this->token()
            );
            session(['notification_unread_count' => $unreadCount]);

            return response()->json([
                'success' => true,
                'unread_count' => $unreadCount,
                'notifications' => $notifications,
            ]);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Notifications could not be loaded. Please try again.',
            ], 503);
        }
    }

    public function updatePreferences(Request $request, SupabaseData $db): RedirectResponse
    {
        $request->validate([
            'email_enabled' => 'nullable|boolean',
            'push_enabled' => 'nullable|boolean',
            'push_permission_confirmed' => 'nullable|boolean',
            'marketing_email_enabled' => 'nullable|boolean',
        ]);
        $email = (string) session('supabase.user.email', '');
        $verified = session('supabase.user.email_confirmed_at') || session('supabase.user.confirmed_at');
        if ($request->boolean('email_enabled') && (! $verified || ! filter_var($email, FILTER_VALIDATE_EMAIL))) {
            return back()->withErrors(['email_enabled' => 'Verify your account email before enabling email notifications.']);
        }

        try {
            $existing = $db->select('user_notification_preferences', [
                'select' => 'user_id,email_enabled,push_enabled',
                'user_id' => 'eq.'.$this->userId(),
                'limit' => 1,
            ], $this->token());
            $current = $existing[0] ?? [];
            if ($request->boolean('push_enabled') && empty($current['push_enabled']) && ! $request->boolean('push_permission_confirmed')) {
                return back()->withErrors(['push_enabled' => 'Enable browser permission on this device before saving push notifications.']);
            }

            $payload = [
                'user_id' => $this->userId(),
                'email_enabled' => $request->boolean('email_enabled'),
                'push_enabled' => $request->boolean('push_enabled'),
                'marketing_email_enabled' => $request->boolean('marketing_email_enabled'),
                'updated_at' => now()->toIso8601String(),
            ];
            if ($existing) {
                $db->update('user_notification_preferences', ['user_id' => 'eq.'.$this->userId()], $payload, $this->token());
            } else {
                $db->insert('user_notification_preferences', $payload, $this->token());
            }

            return back()->with('status', 'Your notification preferences have been saved.');
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withErrors(['notifications' => 'We could not save your notification preferences. Please try again.']);
        }
    }

    public function testNotification(NotificationService $notifications): JsonResponse
    {
        $result = $notifications->sendTest($this->userId());
        $success = (bool) ($result['in_app'] ?? false);

        return response()->json([
            'success' => $success,
            'channels' => [
                'in_app' => $success,
                'push' => $result['push'] ?? null,
                'email' => $result['email'] ?? null,
            ],
            'message' => $success
                ? 'A test alert has been added to your Veyora inbox.'
                : 'We could not create a test alert. Please try again.',
        ], $success ? 200 : 503);
    }

    public function confirmPushPermission(Request $request): RedirectResponse|JsonResponse
    {
        $request->validate(['granted'=>'required|boolean']);
        $granted = $request->boolean('granted');
        $request->session()->put('veyora_push_permission', $granted);
        return $request->expectsJson()
            ? response()->json(['saved'=>true,'granted'=>$granted])
            : back();
    }

    public function markRead(string $id, SupabaseData $db): RedirectResponse
    {
        try {
            $updated = $db->update(
                'user_notifications',
                ['id' => 'eq.'.$id, 'user_id' => 'eq.'.$this->userId(), 'is_read' => 'eq.false'],
                ['is_read' => true],
                $this->token()
            );
            if ($updated) {
                session(['notification_unread_count' => max(0, (int) session('notification_unread_count', 0) - 1)]);
            }
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withErrors(['notifications' => 'We could not update that notification. Please try again.']);
        }

        return back()->with('status', 'Notification marked as read.');
    }

    public function markAllRead(SupabaseData $db): RedirectResponse
    {
        try {
            $db->update(
                'user_notifications',
                ['user_id' => 'eq.'.$this->userId(), 'is_read' => 'eq.false'],
                ['is_read' => true],
                $this->token()
            );
            session(['notification_unread_count' => 0]);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withErrors(['notifications' => 'We could not update your notifications. Please try again.']);
        }

        return back()->with('status', 'All notifications marked as read.');
    }

    public function open(string $id, SupabaseData $db): RedirectResponse
    {
        try {
            $rows = $db->select(
                'user_notifications',
                [
                    'select' => 'id,user_id,action_url,is_read',
                    'id' => 'eq.'.$id,
                    'user_id' => 'eq.'.$this->userId(),
                    'limit' => 1,
                ],
                $this->token()
            );
        } catch (RuntimeException $exception) {
            report($exception);

            return redirect()->route('notifications.index')
                ->withErrors(['notifications' => 'We could not open that notification. Please try again.']);
        }

        $notification = $rows[0] ?? null;
        abort_unless($notification, 404);

        try {
            $destination = $this->availableDestination($notification['action_url'] ?? null, $db);
            if (empty($notification['is_read'])) {
                $updated = $db->update(
                    'user_notifications',
                    ['id' => 'eq.'.$id, 'user_id' => 'eq.'.$this->userId(), 'is_read' => 'eq.false'],
                    ['is_read' => true],
                    $this->token()
                );
                if ($updated) {
                    session(['notification_unread_count' => max(0, (int) session('notification_unread_count', 0) - 1)]);
                }
            }
        } catch (RuntimeException $exception) {
            report($exception);

            return redirect()->route('notifications.index')
                ->withErrors(['notifications' => 'We could not open that notification. Please try again.']);
        }

        if ($destination === null) {
            return redirect()->route('notifications.index')
                ->with('status', 'This notification has no available destination. It has been marked as read.');
        }

        return redirect()->to($destination);
    }

    private function availableDestination(?string $actionUrl, SupabaseData $db): ?string
    {
        $destination = $this->internalDestination($actionUrl);
        if ($destination === null) {
            return null;
        }

        $path = parse_url($destination, PHP_URL_PATH) ?: '/';
        $role = (string) session('supabase.profile.role', 'customer');
        if (((str_starts_with($path, '/supplier/') || $path === '/supplier') && ! in_array($role, ['supplier', 'admin'], true))
            || ((str_starts_with($path, '/admin/') || $path === '/admin') && $role !== 'admin')
            || ((str_starts_with($path, '/support/') || $path === '/support') && ! in_array($role, ['support', 'admin'], true))) {
            return null;
        }

        if (preg_match('#^/orders/([^/]+)$#', $path, $matches)) {
            $orders = $db->select('orders', [
                'select' => 'id',
                'id' => 'eq.'.$matches[1],
                'customer_id' => 'eq.'.$this->userId(),
                'limit' => 1,
            ], $this->token());

            return $orders ? $destination : null;
        }

        if (preg_match('#^/products/([^/]+)$#', $path, $matches)) {
            $products = $db->select('products', [
                'select' => 'id',
                'slug' => 'eq.'.rawurldecode($matches[1]),
                'status' => 'eq.active',
                'limit' => 1,
            ], $this->token());

            return $products ? $destination : null;
        }

        try {
            app('router')->getRoutes()->match(Request::create($destination, 'GET'));
        } catch (NotFoundHttpException|MethodNotAllowedHttpException) {
            return null;
        }

        return $destination;
    }

    private function internalDestination(?string $actionUrl): ?string
    {
        if (! $actionUrl || preg_match('/[\x00-\x1F\\\\]/', $actionUrl)) {
            return null;
        }

        $parts = parse_url($actionUrl);
        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $path = $parts['path'] ?? '/';
        if (! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return null;
        }

        if (! isset($parts['host'])) {
            if (! str_starts_with($actionUrl, '/') || str_starts_with($actionUrl, '//')) {
                return null;
            }

            return $actionUrl;
        }

        $allowedHosts = array_filter([
            request()->getHost(),
            parse_url((string) config('app.url'), PHP_URL_HOST),
        ]);
        if (! in_array(strtolower($parts['host']), array_map('strtolower', $allowedHosts), true)
            || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        return $path
            .(isset($parts['query']) ? '?'.$parts['query'] : '')
            .(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
    }
}
