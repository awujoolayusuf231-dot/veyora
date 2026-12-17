<?php

namespace Tests\Feature;

use App\Services\NotificationService;
use App\Services\SupabaseData;
use Illuminate\Support\Facades\Http;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class NotificationServiceTest extends TestCase
{
    public function test_notification_is_saved_without_external_delivery_when_channels_are_disabled(): void
    {
        config(['onesignal.app_id' => 'test-app', 'onesignal.rest_api_key' => 'test-key']);
        Http::fake();
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminInsert')
            ->once()
            ->with('user_notifications', Mockery::on(fn (array $row) => $row['user_id'] === 'buyer-1'
                && $row['event_key'] === 'order-paid:1'))
            ->andReturn([]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('user_notification_preferences', Mockery::type('array'))
            ->andReturn([['email_enabled' => false, 'push_enabled' => false]]);

        $result = (new NotificationService($db))->notify(
            'buyer-1',
            'Payment confirmed',
            'Your order is paid.',
            'payment',
            'https://example.test/orders/1',
            'order-paid:1'
        );

        $this->assertSame('created', $result['in_app']['status']);
        $this->assertSame('disabled', $result['push']['status']);
        $this->assertSame('disabled', $result['email']['status']);
        Http::assertNothingSent();
    }

    public function test_provider_acceptance_is_not_reported_as_confirmed_delivery(): void
    {
        config([
            'onesignal.app_id' => 'test-app',
            'onesignal.rest_api_key' => 'test-key',
            'onesignal.email_sender' => 'verified@example.test',
        ]);
        Http::fake(['api.onesignal.com/*' => Http::response(['id' => 'email-1', 'recipients' => 1], 200)]);
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminInsert')->once()->andReturn([]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('user_notification_preferences', Mockery::type('array'))
            ->andReturn([['email_enabled' => true, 'push_enabled' => false]]);

        $result = (new NotificationService($db))->notify(
            'buyer-1',
            'Payment confirmed',
            'Your order is paid.',
            'payment',
            'https://example.test/orders/1',
            'order-paid:1'
        );

        $this->assertSame('accepted', $result['email']['status']);
        $this->assertFalse($result['email']['delivery_confirmed']);
        $this->assertSame('disabled', $result['push']['status']);
        Http::assertSent(fn ($request) => ($request['target_channel'] ?? null) === 'email'
            && ($request['email_from_address'] ?? null) === 'verified@example.test'
            && ($request['include_aliases']['external_id'][0] ?? null) === 'buyer-1');
    }

    public function test_email_provider_failure_does_not_prevent_push_delivery_and_redacts_email_diagnostics(): void
    {
        config([
            'onesignal.app_id' => 'test-app',
            'onesignal.rest_api_key' => 'test-secret',
            'onesignal.email_sender' => 'verified@example.test',
        ]);
        Http::fake(function ($request) {
            if (($request['target_channel'] ?? null) === 'email') {
                return Http::response(['errors' => ['Sender rejected for buyer@example.test']], 400);
            }

            return Http::response(['id' => 'push-1', 'recipients' => 1], 200);
        });
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminInsert')->once()->andReturn([]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('user_notification_preferences', Mockery::type('array'))
            ->andReturn([['email_enabled' => true, 'push_enabled' => true]]);

        $result = (new NotificationService($db))->notify('buyer-1', 'Update', 'Message');

        $this->assertSame('failed', $result['email']['status']);
        $this->assertStringNotContainsString('buyer@example.test', $result['email']['message']);
        $this->assertSame('accepted', $result['push']['status']);
        $this->assertFalse($result['push']['delivery_confirmed']);
        Http::assertSentCount(2);
    }

    public function test_email_is_disabled_when_a_verified_sender_is_not_configured(): void
    {
        config([
            'onesignal.app_id' => 'test-app',
            'onesignal.rest_api_key' => 'test-key',
            'onesignal.email_sender' => null,
        ]);
        Http::fake();
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminInsert')->once()->andReturn([]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('user_notification_preferences', Mockery::type('array'))
            ->andReturn([['email_enabled' => true, 'push_enabled' => false]]);

        $result = (new NotificationService($db))->notify('buyer-1', 'Update', 'Message');

        $this->assertSame('disabled', $result['email']['status']);
        $this->assertStringContainsString('ONESIGNAL_EMAIL_SENDER', $result['email']['message']);
        Http::assertNothingSent();
    }

    public function test_duplicate_event_is_suppressed_without_repeating_external_delivery(): void
    {
        config(['onesignal.app_id' => 'test-app', 'onesignal.rest_api_key' => 'test-key']);
        Http::fake();
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminInsert')
            ->once()
            ->andThrow(new RuntimeException('duplicate key value violates unique constraint'));
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('user_notifications', Mockery::on(fn (array $query) => $query['user_id'] === 'eq.buyer-1'
                && $query['event_key'] === 'eq.order-paid:1'))
            ->andReturn([['id' => 'notification-1']]);

        $result = (new NotificationService($db))->notify('buyer-1', 'Update', 'Message', 'general', null, 'order-paid:1');

        $this->assertSame('duplicate', $result['in_app']['status']);
        $this->assertSame('skipped', $result['push']['status']);
        $this->assertSame('skipped', $result['email']['status']);
        Http::assertNothingSent();
    }

    public function test_preference_lookup_failure_does_not_undo_in_app_notification(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminInsert')->once()->andReturn([]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('user_notification_preferences', Mockery::type('array'))
            ->andThrow(new RuntimeException('preferences unavailable'));

        $result = (new NotificationService($db))->notify('buyer-1', 'Update', 'Message');

        $this->assertSame('created', $result['in_app']['status']);
        $this->assertSame('failed', $result['push']['status']);
        $this->assertSame('failed', $result['email']['status']);
    }

    public function test_supported_activity_types_are_preserved(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminInsert')
            ->once()
            ->with('user_notifications', Mockery::on(fn (array $row) => $row['type'] === 'review'))
            ->andReturn([]);
        $db->shouldReceive('adminSelect')->once()->andReturn([]);

        $result = (new NotificationService($db))->notify(
            'buyer-1',
            'A review was posted',
            'A buyer reviewed your product.',
            'review'
        );

        $this->assertSame('disabled', $result['email']['status']);
    }

    public function test_test_notification_reports_each_enabled_channel(): void
    {
        config([
            'onesignal.app_id' => 'test-app',
            'onesignal.rest_api_key' => 'test-key',
            'onesignal.email_sender' => 'verified@example.test',
        ]);
        Http::fake(['api.onesignal.com/*' => Http::response(['id' => 'push-1', 'recipients' => 0], 200)]);
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminInsert')
            ->once()
            ->with('user_notifications', Mockery::on(fn (array $row) => str_starts_with($row['event_key'], 'notification-test:buyer-1:')))
            ->andReturn([]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('user_notification_preferences', Mockery::type('array'))
            ->andReturn([['email_enabled' => false, 'push_enabled' => true]]);

        $result = (new NotificationService($db))->sendTest('buyer-1');

        $this->assertNotEmpty($result['event_key']);
        $this->assertSame('created', $result['channels']['in_app']['status']);
        $this->assertSame('accepted_no_recipients', $result['channels']['push']['status']);
        $this->assertSame('disabled', $result['channels']['email']['status']);
    }
}
