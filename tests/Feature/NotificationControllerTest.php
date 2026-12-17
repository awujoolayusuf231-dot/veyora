<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureSupabaseAuthenticated;
use App\Services\NotificationService;
use App\Services\SupabaseData;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class NotificationControllerTest extends TestCase
{
    private const USER_ID = 'buyer-1';

    private const TOKEN = 'buyer-access-token';

    public function test_notification_summary_is_authenticated_user_scoped_and_returns_unread_count(): void
    {
        $recent = [[
            'id' => 'bcff83e0-91a6-42c0-948b-a2f7b447612b',
            'title' => 'Order update',
            'message' => 'Your order has shipped.',
            'type' => 'shipping',
            'action_url' => '/account',
            'is_read' => false,
            'created_at' => now()->toIso8601String(),
        ]];
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')
            ->once()
            ->with('user_notifications', Mockery::on(fn (array $query) => ($query['user_id'] ?? null) === 'eq.'.self::USER_ID
                && ($query['order'] ?? null) === 'created_at.desc'
                && ($query['limit'] ?? null) === 5
            ), self::TOKEN)
            ->andReturn($recent);
        $db->shouldReceive('count')
            ->once()
            ->with('user_notifications', Mockery::on(fn (array $query) => ($query['user_id'] ?? null) === 'eq.'.self::USER_ID
                && ($query['is_read'] ?? null) === 'eq.false'
            ), self::TOKEN)
            ->andReturn(3);
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->authenticatedSession())
            ->getJson(route('notifications.summary'));

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('unread_count', 3)
            ->assertJsonPath('notifications.0.title', 'Order update')
            ->assertSessionHas('notification_unread_count', 3);
    }

    public function test_notification_summary_returns_an_error_response_when_the_database_is_unavailable(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')->once()->andThrow(new RuntimeException('database unavailable'));
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->authenticatedSession())
            ->getJson(route('notifications.summary'));

        $response->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Notifications could not be loaded. Please try again.');
    }

    public function test_notification_summary_keeps_recent_rows_when_the_unread_count_fails(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')->once()->andReturn([[
            'id' => 'bcff83e0-91a6-42c0-948b-a2f7b447612b',
            'title' => 'Payment confirmed',
            'message' => 'Your order is paid.',
            'type' => 'payment',
            'action_url' => '/account',
            'is_read' => false,
            'created_at' => now()->toIso8601String(),
        ]]);
        $db->shouldReceive('count')->once()->andThrow(new RuntimeException('count unavailable'));
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->authenticatedSession())
            ->getJson(route('notifications.summary'));

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('unread_count', null)
            ->assertJsonPath('notifications.0.title', 'Payment confirmed');
    }

    public function test_notification_history_filters_by_read_state_and_paginates(): void
    {
        $notifications = array_map(fn (int $index) => [
            'id' => sprintf('bcff83e0-91a6-42c0-948b-%012d', $index + 1),
            'title' => 'Unread update '.$index,
            'message' => 'A notification message.',
            'type' => 'order',
            'action_url' => '/account',
            'is_read' => false,
            'created_at' => now()->toIso8601String(),
        ], range(0, 20));

        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')
            ->once()
            ->with('user_notifications', Mockery::on(fn (array $query) => ($query['user_id'] ?? null) === 'eq.'.self::USER_ID
                && ($query['is_read'] ?? null) === 'eq.false'
                && ($query['order'] ?? null) === 'created_at.desc'
                && ($query['offset'] ?? null) === 20
                && ($query['limit'] ?? null) === 21
            ), self::TOKEN)
            ->andReturn($notifications);
        $db->shouldReceive('count')
            ->once()
            ->with('user_notifications', Mockery::on(fn (array $query) => ($query['user_id'] ?? null) === 'eq.'.self::USER_ID && ! isset($query['is_read'])
            ), self::TOKEN)
            ->andReturn(42);
        $db->shouldReceive('count')
            ->once()
            ->with('user_notifications', Mockery::on(fn (array $query) => ($query['user_id'] ?? null) === 'eq.'.self::USER_ID && ($query['is_read'] ?? null) === 'eq.false'
            ), self::TOKEN)
            ->andReturn(9);
        $db->shouldReceive('select')
            ->once()
            ->with('user_notification_preferences', Mockery::type('array'), self::TOKEN)
            ->andReturn([['email_enabled' => false, 'push_enabled' => false, 'marketing_email_enabled' => false]]);
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->authenticatedSession())
            ->get(route('notifications.index', ['filter' => 'unread', 'page' => 2]));

        $response->assertOk()
            ->assertViewHas('filter', 'unread')
            ->assertViewHas('page', 2)
            ->assertViewHas('totalCount', 42)
            ->assertViewHas('unreadCount', 9)
            ->assertViewHas('hasMore', true)
            ->assertSee('Unread update 0')
            ->assertSee('A notification message.')
            ->assertSee('Older');
    }

    public function test_notification_history_can_filter_read_notifications(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')
            ->once()
            ->with('user_notifications', Mockery::on(fn (array $query) => ($query['user_id'] ?? null) === 'eq.'.self::USER_ID
                && ($query['is_read'] ?? null) === 'eq.true'
            ), self::TOKEN)
            ->andReturn([]);
        $db->shouldReceive('count')->twice()->andReturn(3, 2);
        $db->shouldReceive('select')
            ->once()
            ->with('user_notification_preferences', Mockery::type('array'), self::TOKEN)
            ->andReturn([]);
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->authenticatedSession())
            ->get(route('notifications.index', ['filter' => 'read']));

        $response->assertOk()
            ->assertViewHas('filter', 'read')
            ->assertSee('No read notifications yet.');
    }

    public function test_notification_history_shows_a_styled_empty_state(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')->once()->andReturn([]);
        $db->shouldReceive('count')->twice()->andReturn(0, 0);
        $db->shouldReceive('select')->once()->andReturn([]);
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->authenticatedSession())
            ->get(route('notifications.index'));

        $response->assertOk()
            ->assertSee('nc-empty-state', false)
            ->assertSee("You're all caught up.");
    }

    public function test_notification_history_keeps_rows_visible_when_count_queries_fail(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')
            ->once()
            ->with('user_notifications', Mockery::type('array'), self::TOKEN)
            ->andReturn([[
                'id' => 'bcff83e0-91a6-42c0-948b-a2f7b447612b',
                'title' => 'Order is being prepared',
                'message' => 'Your order is in progress.',
                'type' => 'order',
                'action_url' => '/account',
                'is_read' => false,
                'created_at' => now()->toIso8601String(),
            ]]);
        $db->shouldReceive('count')->once()->andThrow(new RuntimeException('count unavailable'));
        $db->shouldReceive('select')
            ->once()
            ->with('user_notification_preferences', Mockery::type('array'), self::TOKEN)
            ->andReturn([]);
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->authenticatedSession())
            ->get(route('notifications.index'));

        $response->assertOk()
            ->assertViewHas('loadError', null)
            ->assertViewHas('countsError')
            ->assertSee('Order is being prepared')
            ->assertSee('Notification counts are temporarily unavailable.')
            ->assertDontSee('Notifications unavailable');
    }

    public function test_notification_test_confirms_in_app_visibility_with_the_current_user_token(): void
    {
        $eventKey = 'notification-test:buyer-1:test-event';
        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('sendTest')
            ->once()
            ->with(self::USER_ID)
            ->andReturn([
                'event_key' => $eventKey,
                'channels' => [
                    'in_app' => ['status' => 'created', 'message' => 'Saved.'],
                    'push' => ['status' => 'disabled', 'message' => 'Preference is disabled.'],
                    'email' => ['status' => 'disabled', 'message' => 'Preference is disabled.'],
                ],
            ]);
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')
            ->once()
            ->with('user_notifications', Mockery::on(fn (array $query) => ($query['user_id'] ?? null) === 'eq.'.self::USER_ID
                && ($query['event_key'] ?? null) === 'eq.'.$eventKey), self::TOKEN)
            ->andReturn([['id' => 'bcff83e0-91a6-42c0-948b-a2f7b447612b']]);
        $this->app->instance(NotificationService::class, $notifications);
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->authenticatedSession())
            ->postJson(route('notifications.test'));

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('channels.in_app.status', 'verified')
            ->assertJsonPath('channels.push.status', 'disabled')
            ->assertJsonPath('channels.email.status', 'disabled');
    }

    public function test_push_confirmation_requires_permission_and_an_active_subscription(): void
    {
        $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->authenticatedSession())
            ->postJson(route('notifications.push-permission'), ['granted' => true, 'opted_in' => false])
            ->assertStatus(422)
            ->assertJsonPath('saved', false)
            ->assertSessionMissing('veyora_push_subscription_confirmed');

        $this->withSession($this->authenticatedSession())
            ->postJson(route('notifications.push-permission'), ['granted' => true, 'opted_in' => true])
            ->assertOk()
            ->assertJsonPath('saved', true)
            ->assertSessionHas('veyora_push_subscription_confirmed', true);
    }

    public function test_push_preference_cannot_be_enabled_without_confirmed_browser_subscription(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')
            ->once()
            ->with('user_notification_preferences', Mockery::type('array'), self::TOKEN)
            ->andReturn([]);
        $db->shouldNotReceive('insert');
        $db->shouldNotReceive('update');
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->authenticatedSession())
            ->post(route('notifications.preferences'), [
                'push_enabled' => '1',
                'push_permission_confirmed' => '1',
            ]);

        $response->assertRedirect()
            ->assertSessionHasErrors('push_enabled');
    }

    public function test_opening_a_notification_marks_it_read_and_redirects_to_its_internal_destination(): void
    {
        $id = 'bcff83e0-91a6-42c0-948b-a2f7b447612b';
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')
            ->once()
            ->with('user_notifications', Mockery::on(fn (array $query) => ($query['id'] ?? null) === 'eq.'.$id && ($query['user_id'] ?? null) === 'eq.'.self::USER_ID
            ), self::TOKEN)
            ->andReturn([[
                'id' => $id,
                'user_id' => self::USER_ID,
                'action_url' => route('account'),
                'is_read' => false,
            ]]);
        $db->shouldReceive('update')
            ->once()
            ->with('user_notifications', Mockery::on(fn (array $query) => ($query['id'] ?? null) === 'eq.'.$id
                && ($query['user_id'] ?? null) === 'eq.'.self::USER_ID
                && ($query['is_read'] ?? null) === 'eq.false'
            ), ['is_read' => true], self::TOKEN)
            ->andReturn([['id' => $id]]);
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->authenticatedSession() + ['notification_unread_count' => 2])
            ->post(route('notifications.open', $id));

        $response->assertRedirect(route('account'))
            ->assertSessionHas('notification_unread_count', 1);
    }

    public function test_order_notification_opens_only_the_current_users_order(): void
    {
        $id = 'bcff83e0-91a6-42c0-948b-a2f7b447612b';
        $orderId = 'c0d479d0-4820-4b89-9d6f-4e9088af4620';
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')
            ->once()
            ->with('user_notifications', Mockery::type('array'), self::TOKEN)
            ->andReturn([[
                'id' => $id,
                'user_id' => self::USER_ID,
                'action_url' => route('orders.show', $orderId),
                'is_read' => false,
            ]]);
        $db->shouldReceive('select')
            ->once()
            ->with('orders', Mockery::on(fn (array $query) => ($query['id'] ?? null) === 'eq.'.$orderId
                && ($query['customer_id'] ?? null) === 'eq.'.self::USER_ID
            ), self::TOKEN)
            ->andReturn([['id' => $orderId]]);
        $db->shouldReceive('update')->once()->andReturn([['id' => $id]]);
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->authenticatedSession())
            ->post(route('notifications.open', $id));

        $response->assertRedirect(route('orders.show', $orderId));
    }

    public function test_external_or_unavailable_destinations_are_not_followed(): void
    {
        $id = 'bcff83e0-91a6-42c0-948b-a2f7b447612b';
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')->once()->andReturn([[
            'id' => $id,
            'user_id' => self::USER_ID,
            'action_url' => 'https://outside.example/phishing',
            'is_read' => false,
        ]]);
        $db->shouldReceive('update')->once()->andReturn([['id' => $id]]);
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->authenticatedSession() + ['notification_unread_count' => 1])
            ->post(route('notifications.open', $id));

        $response->assertRedirect(route('notifications.index'))
            ->assertSessionHas('status', 'This notification has no available destination. It has been marked as read.')
            ->assertSessionHas('notification_unread_count', 0);
    }

    public function test_same_host_scheme_relative_destination_is_rejected(): void
    {
        $id = 'bcff83e0-91a6-42c0-948b-a2f7b447612b';
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')->once()->andReturn([[
            'id' => $id,
            'user_id' => self::USER_ID,
            'action_url' => rtrim(config('app.url'), '/').'//outside.example/phishing',
            'is_read' => false,
        ]]);
        $db->shouldReceive('update')->once()->andReturn([['id' => $id]]);
        $this->app->instance(SupabaseData::class, $db);

        $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->authenticatedSession())
            ->post(route('notifications.open', $id))
            ->assertRedirect(route('notifications.index'));
    }

    public function test_customer_cannot_open_a_supplier_notification_destination(): void
    {
        $id = 'bcff83e0-91a6-42c0-948b-a2f7b447612b';
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')->once()->andReturn([[
            'id' => $id,
            'user_id' => self::USER_ID,
            'action_url' => route('supplier.dashboard'),
            'is_read' => false,
        ]]);
        $db->shouldReceive('update')->once()->andReturn([['id' => $id]]);
        $this->app->instance(SupabaseData::class, $db);

        $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->authenticatedSession())
            ->post(route('notifications.open', $id))
            ->assertRedirect(route('notifications.index'));
    }

    public function test_mark_all_read_is_scoped_to_the_current_user(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('update')
            ->once()
            ->with('user_notifications', Mockery::on(fn (array $query) => ($query['user_id'] ?? null) === 'eq.'.self::USER_ID
                && ($query['is_read'] ?? null) === 'eq.false'
            ), ['is_read' => true], self::TOKEN)
            ->andReturn([]);
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->authenticatedSession() + ['notification_unread_count' => 6])
            ->post(route('notifications.read-all'));

        $response->assertRedirect()
            ->assertSessionHas('notification_unread_count', 0);
    }

    public function test_mark_one_read_is_scoped_and_decrements_the_unread_badge(): void
    {
        $id = 'bcff83e0-91a6-42c0-948b-a2f7b447612b';
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('update')
            ->once()
            ->with('user_notifications', Mockery::on(fn (array $query) => ($query['id'] ?? null) === 'eq.'.$id
                && ($query['user_id'] ?? null) === 'eq.'.self::USER_ID
                && ($query['is_read'] ?? null) === 'eq.false'
            ), ['is_read' => true], self::TOKEN)
            ->andReturn([['id' => $id]]);
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->authenticatedSession() + ['notification_unread_count' => 3])
            ->post(route('notifications.read', $id));

        $response->assertRedirect()
            ->assertSessionHas('notification_unread_count', 2);
    }

    public function test_notification_from_another_user_is_not_openable(): void
    {
        $id = 'bcff83e0-91a6-42c0-948b-a2f7b447612b';
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')
            ->once()
            ->with('user_notifications', Mockery::on(fn (array $query) => ($query['id'] ?? null) === 'eq.'.$id && ($query['user_id'] ?? null) === 'eq.'.self::USER_ID
            ), self::TOKEN)
            ->andReturn([]);
        $db->shouldNotReceive('update');
        $this->app->instance(SupabaseData::class, $db);

        $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->authenticatedSession())
            ->post(route('notifications.open', $id))
            ->assertNotFound();
    }

    private function authenticatedSession(): array
    {
        return [
            'supabase' => [
                'user' => ['id' => self::USER_ID, 'email' => 'buyer@example.test'],
                'profile' => ['role' => 'customer'],
                'access_token' => self::TOKEN,
            ],
        ];
    }
}
