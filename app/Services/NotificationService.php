<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class NotificationService
{
    public function __construct(private SupabaseData $db) {}

    public function notify(
        string $userId,
        string $title,
        string $message,
        string $type = 'general',
        ?string $actionUrl = null,
        ?string $eventKey = null
    ): array {
        $channels = [
            'in_app' => $this->channelResult('failed', 'Notification was not saved.'),
            'push' => $this->channelResult('failed', 'Push preferences could not be loaded.'),
            'email' => $this->channelResult('failed', 'Email preferences could not be loaded.'),
        ];

        if ($userId === '') {
            $channels['in_app'] = $this->channelResult('failed', 'The notification recipient is missing.');

            return $channels;
        }

        $type = in_array($type, [
            'general', 'order', 'payment', 'shipping', 'refund', 'supplier',
            'subscription', 'system', 'message', 'product', 'review', 'account',
        ], true) ? $type : 'general';

        try {
            $this->db->adminInsert('user_notifications', [
                'user_id' => $userId,
                'title' => mb_substr($title, 0, 180),
                'message' => mb_substr($message, 0, 1000),
                'type' => $type,
                'action_url' => $actionUrl,
                'is_read' => false,
                'event_key' => $eventKey,
                'created_at' => now()->toIso8601String(),
            ]);
            $channels['in_app'] = $this->channelResult('created', 'Notification saved to the in-app inbox.');
        } catch (Throwable $exception) {
            if ($eventKey !== null && $eventKey !== '' && $this->eventExists($userId, $eventKey)) {
                Log::info('Duplicate Veyora notification event suppressed.');

                return [
                    'in_app' => $this->channelResult('duplicate', 'An in-app notification for this event already exists.'),
                    'push' => $this->channelResult('skipped', 'Duplicate event; external delivery was not repeated.'),
                    'email' => $this->channelResult('skipped', 'Duplicate event; external delivery was not repeated.'),
                ];
            }

            $this->logFailure('in_app', $exception);
            $channels['in_app'] = $this->channelResult('failed', 'The in-app notification could not be saved.');
        }

        try {
            $rows = $this->db->adminSelect('user_notification_preferences', [
                'select' => 'email_enabled,push_enabled',
                'user_id' => 'eq.'.$userId,
                'limit' => 1,
            ]);
            $preferences = $rows[0] ?? [];
        } catch (Throwable $exception) {
            $this->logFailure('preferences', $exception);
            $channels['push'] = $this->channelResult('failed', 'Push was not sent because preferences could not be loaded.');
            $channels['email'] = $this->channelResult('failed', 'Email was not sent because preferences could not be loaded.');

            return $channels;
        }

        foreach (['email', 'push'] as $channel) {
            $preference = $channel.'_enabled';
            if (! filter_var($preferences[$preference] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $channels[$channel] = $this->channelResult('disabled', ucfirst($channel).' notifications are disabled in account preferences.');

                continue;
            }

            $channels[$channel] = $this->send($userId, $title, $message, $actionUrl, $channel);
        }

        return $channels;
    }

    public function sendTest(string $userId): array
    {
        $eventKey = $userId === '' ? null : 'notification-test:'.$userId.':'.Str::uuid();
        $channels = [
            'in_app' => $this->channelResult('failed', 'The test notification could not be saved.'),
            'push' => $this->channelResult('disabled', 'Push was not tested because the preference is disabled.'),
            'email' => $this->channelResult('disabled', 'Email was not tested because the preference is disabled.'),
        ];

        if ($eventKey === null) {
            $channels['in_app'] = $this->channelResult('failed', 'The notification recipient is missing.');

            return ['event_key' => null, 'channels' => $channels];
        }

        try {
            $this->db->adminInsert('user_notifications', [
                'user_id' => $userId,
                'title' => 'Veyora notification test',
                'message' => 'Your notification centre is connected. Important order and account updates will appear here.',
                'type' => 'system',
                'action_url' => url('/notifications'),
                'is_read' => false,
                'event_key' => $eventKey,
                'created_at' => now()->toIso8601String(),
            ]);
            $channels['in_app'] = $this->channelResult('created', 'Test notification saved; checking user access.');
        } catch (Throwable $exception) {
            $this->logFailure('in_app_test', $exception);
            $channels['in_app'] = $this->channelResult('failed', 'The test notification could not be saved.');
        }

        try {
            $rows = $this->db->adminSelect('user_notification_preferences', [
                'select' => 'email_enabled,push_enabled',
                'user_id' => 'eq.'.$userId,
                'limit' => 1,
            ]);
            $preferences = $rows[0] ?? [];
        } catch (Throwable $exception) {
            $this->logFailure('preference_test', $exception);
            $channels['push'] = $this->channelResult('failed', 'Push could not be tested because preferences could not be loaded.');
            $channels['email'] = $this->channelResult('failed', 'Email could not be tested because preferences could not be loaded.');

            return ['event_key' => $eventKey, 'channels' => $channels];
        }

        foreach (['email', 'push'] as $channel) {
            $preference = $channel.'_enabled';
            if (! filter_var($preferences[$preference] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $channels[$channel] = $this->channelResult('disabled', ucfirst($channel).' notifications are disabled in account preferences.');

                continue;
            }

            $channels[$channel] = $this->send(
                $userId,
                'Veyora notification test',
                'Your '.$channel.' notifications are enabled for this account.',
                url('/notifications'),
                $channel
            );
        }

        return ['event_key' => $eventKey, 'channels' => $channels];
    }

    private function send(string $userId, string $title, string $message, ?string $actionUrl, string $channel): array
    {
        $appId = (string) config('onesignal.app_id');
        $apiKey = (string) config('onesignal.rest_api_key');
        $sender = (string) config('onesignal.email_sender');
        $missing = [];

        if ($appId === '') {
            $missing[] = 'ONESIGNAL_APP_ID';
        }
        if ($apiKey === '') {
            $missing[] = 'ONESIGNAL_REST_API_KEY';
        }
        if ($channel === 'email' && ! filter_var($sender, FILTER_VALIDATE_EMAIL)) {
            $missing[] = 'ONESIGNAL_EMAIL_SENDER (verified email address)';
        }
        if ($missing) {
            $message = 'Delivery is not configured. Set '.implode(', ', $missing).' in Hostinger and verify the sender in OneSignal.';
            Log::warning('OneSignal channel is disabled by missing configuration.', ['channel' => $channel, 'missing' => $missing]);

            return $this->channelResult('disabled', $message);
        }

        $payload = [
            'app_id' => $appId,
            'include_aliases' => ['external_id' => [$userId]],
            'target_channel' => $channel,
            'name' => 'Veyora '.$channel.' notification',
        ];

        if ($channel === 'email') {
            $payload['email_subject'] = $title;
            $payload['email_body'] = '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#24372d;line-height:1.6"><h2>'.e($title).'</h2><p>'.nl2br(e($message)).'</p><p><a href="'.e($actionUrl ?: url('/notifications')).'">Open Veyora</a></p><p style="font-size:12px">You received this because email notifications are enabled. <a href="[unsubscribe_url]">Unsubscribe</a></p></body></html>';
            $payload['email_from_name'] = config('marketplace.name', 'Veyora Market');
            $payload['email_from_address'] = $sender;
        } else {
            $payload['headings'] = ['en' => $title];
            $payload['contents'] = ['en' => $message];
            $payload['url'] = $actionUrl ?: url('/notifications');
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Key '.$apiKey,
                'Content-Type' => 'application/json',
            ])->timeout(12)->post('https://api.onesignal.com/notifications', $payload);
            $body = $response->json() ?? [];
            $providerId = data_get($body, 'id');
            $error = $this->providerError($body, $apiKey);

            if ($response->failed() || ! is_string($providerId) || $providerId === '') {
                Log::warning('OneSignal did not accept a notification.', [
                    'channel' => $channel,
                    'http_status' => $response->status(),
                    'provider_error' => $error,
                ]);

                return $this->channelResult(
                    'failed',
                    $error ?: 'OneSignal did not accept the notification request.',
                    ['http_status' => $response->status()]
                );
            }

            $recipients = data_get($body, 'recipients');
            $recipientCount = is_numeric($recipients) ? (int) $recipients : null;
            $status = $recipientCount === 0 ? 'accepted_no_recipients' : 'accepted';
            $statusMessage = $recipientCount === 0
                ? 'OneSignal accepted the request but reported zero recipients; device or inbox receipt is not confirmed.'
                : 'OneSignal accepted the request; device or inbox receipt is not confirmed.';

            Log::info('OneSignal accepted a notification request.', [
                'channel' => $channel,
                'http_status' => $response->status(),
                'provider_id' => $providerId,
                'recipient_count' => $recipientCount,
            ]);

            return $this->channelResult($status, $statusMessage, [
                'http_status' => $response->status(),
                'provider_id' => $providerId,
                'recipient_count' => $recipientCount,
                'delivery_confirmed' => false,
            ]);
        } catch (Throwable $exception) {
            $error = $this->safeDiagnostic($exception->getMessage(), $apiKey);
            Log::warning('OneSignal request failed.', [
                'channel' => $channel,
                'exception_class' => $exception::class,
                'error' => $error,
            ]);

            return $this->channelResult('failed', $error ?: 'OneSignal request failed. Check the application logs.');
        }
    }

    private function eventExists(string $userId, string $eventKey): bool
    {
        try {
            return $this->db->adminSelect('user_notifications', [
                'select' => 'id',
                'user_id' => 'eq.'.$userId,
                'event_key' => 'eq.'.$eventKey,
                'limit' => 1,
            ]) !== [];
        } catch (Throwable $exception) {
            $this->logFailure('idempotency_lookup', $exception);

            return false;
        }
    }

    private function providerError(array $body, string $apiKey): ?string
    {
        $error = $body['errors'] ?? $body['error'] ?? $body['message'] ?? null;
        if ($error === null) {
            return null;
        }

        $text = is_string($error) ? $error : json_encode($error, JSON_UNESCAPED_SLASHES);

        return $text === false ? null : $this->safeDiagnostic($text, $apiKey);
    }

    private function safeDiagnostic(string $message, string $apiKey = ''): string
    {
        if ($apiKey !== '') {
            $message = str_replace($apiKey, '[redacted]', $message);
        }
        $message = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[redacted email]', $message) ?? $message;
        $message = preg_replace('/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b/i', '[redacted id]', $message) ?? $message;
        $message = preg_replace('/\beyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\b/', '[redacted token]', $message) ?? $message;

        return mb_substr($message, 0, 500);
    }

    private function logFailure(string $channel, Throwable $exception): void
    {
        Log::warning('Veyora notification operation failed.', [
            'channel' => $channel,
            'exception_class' => $exception::class,
            'error' => $this->safeDiagnostic($exception->getMessage(), (string) config('onesignal.rest_api_key')),
        ]);
    }

    private function channelResult(string $status, string $message, array $details = []): array
    {
        return ['status' => $status, 'message' => $message] + $details;
    }
}
