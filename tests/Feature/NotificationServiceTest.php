<?php

namespace Tests\Feature;

use App\Services\NotificationService;
use App\Services\SupabaseData;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class NotificationServiceTest extends TestCase
{
    public function test_notification_is_saved_without_external_delivery_when_channels_are_not_enabled(): void
    {
        config(['onesignal.app_id'=>'test-app','onesignal.rest_api_key'=>'test-key']);
        Http::fake();
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminInsert')->once()->with('user_notifications', Mockery::on(fn($row) => $row['user_id']==='buyer-1' && $row['event_key']==='order-paid:1'))->andReturn([]);
        $db->shouldReceive('adminSelect')->once()->andReturn([['email_enabled'=>false,'push_enabled'=>false]]);
        (new NotificationService($db))->notify('buyer-1','Payment confirmed','Your order is paid.','payment','https://example.test/orders/1','order-paid:1');
        Http::assertNothingSent();
    }

    public function test_notification_delivers_only_to_explicitly_enabled_channels(): void
    {
        config(['onesignal.app_id'=>'test-app','onesignal.rest_api_key'=>'test-key']);
        Http::fake(['api.onesignal.com/*'=>Http::response(['id'=>'notification-1'],200)]);
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminInsert')->once()->with('user_notifications', Mockery::on(fn($row) => $row['event_key']==='shipment:ship-1:in_transit'))->andReturn([]);
        $db->shouldReceive('adminSelect')->once()->andReturn([['email_enabled'=>true,'push_enabled'=>false]]);
        (new NotificationService($db))->notify('buyer-1','Package in transit','Your package is moving.','shipping','https://example.test/orders/1','shipment:ship-1:in_transit');
        Http::assertSent(fn($request) => str_contains($request->url(),'api.onesignal.com/notifications')
            && ($request['target_channel'] ?? null)==='email'
            && ($request['include_aliases']['external_id'][0] ?? null)==='buyer-1');
        Http::assertSentCount(1);
    }

    public function test_supported_activity_types_are_preserved(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminInsert')
            ->once()
            ->with('user_notifications', Mockery::on(fn ($row) => $row['type'] === 'review'))
            ->andReturn([]);
        $db->shouldReceive('adminSelect')->once()->andReturn([]);

        (new NotificationService($db))->notify('buyer-1', 'A review was posted', 'A buyer reviewed your product.', 'review');
    }
}
