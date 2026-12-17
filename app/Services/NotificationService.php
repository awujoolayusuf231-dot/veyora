<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class NotificationService
{
    public function __construct(private SupabaseData $db) {}

    public function notify(string $userId, string $title, string $message, string $type = 'general', ?string $actionUrl = null, ?string $eventKey = null): void
    {
        if ($userId === '') return;
        $type = in_array($type, ['general','order','payment','shipping','refund','supplier','subscription','system','message','product','review','account'], true) ? $type : 'general';
        try {
            $this->db->adminInsert('user_notifications', [
                'user_id'=>$userId, 'title'=>mb_substr($title,0,180),
                'message'=>mb_substr($message,0,1000), 'type'=>$type,
                'action_url'=>$actionUrl, 'is_read'=>false, 'event_key'=>$eventKey,
                'created_at'=>now()->toIso8601String(),
            ]);
            $rows = $this->db->adminSelect('user_notification_preferences', [
                'select'=>'email_enabled,push_enabled','user_id'=>'eq.'.$userId,'limit'=>1,
            ]);
            $preferences = $rows[0] ?? [];
            if (!empty($preferences['email_enabled'])) $this->send($userId,$title,$message,$actionUrl,'email');
            if (!empty($preferences['push_enabled'])) $this->send($userId,$title,$message,$actionUrl,'push');
        } catch (Throwable $e) {
            Log::warning('Veyora notification failed.', ['user_id'=>$userId,'error'=>$e->getMessage()]);
        }
    }

    public function sendTest(string $userId): array
    {
        $result = ['in_app'=>false,'push'=>null,'email'=>null];
        if ($userId === '') return $result;
        try {
            $this->db->adminInsert('user_notifications', [
                'user_id'=>$userId, 'title'=>'Veyora notification test',
                'message'=>'Your notification centre is connected. Important order and account updates will appear here.',
                'type'=>'system', 'action_url'=>url('/notifications'), 'is_read'=>false,
                'event_key'=>'notification-test:'.$userId.':'.\Illuminate\Support\Str::uuid(),
                'created_at'=>now()->toIso8601String(),
            ]);
            $result['in_app'] = true;
            $rows = $this->db->adminSelect('user_notification_preferences', [
                'select'=>'email_enabled,push_enabled','user_id'=>'eq.'.$userId,'limit'=>1,
            ]);
            $preferences = $rows[0] ?? [];
            if (!empty($preferences['push_enabled'])) $result['push'] = $this->send($userId,'Veyora notification test','Your browser notifications are working.',url('/notifications'),'push');
            if (!empty($preferences['email_enabled'])) $result['email'] = $this->send($userId,'Veyora notification test','Your email notifications are connected.',url('/notifications'),'email');
        } catch (Throwable $e) {
            Log::warning('Veyora test notification failed.', ['user_id'=>$userId,'error'=>$e->getMessage()]);
        }
        return $result;
    }

    private function send(string $userId,string $title,string $message,?string $actionUrl,string $channel): bool
    {
        $appId=(string)config('onesignal.app_id'); $apiKey=(string)config('onesignal.rest_api_key');
        if ($appId==='' || $apiKey==='') return false;
        $payload=['app_id'=>$appId,'include_aliases'=>['external_id'=>[$userId]],'target_channel'=>$channel,'name'=>'Veyora '.$channel.' notification'];
        if ($channel==='email') {
            $payload['email_subject']=$title;
            $payload['email_body']='<!doctype html><html><body style="font-family:Arial,sans-serif;color:#24372d;line-height:1.6"><h2>'.e($title).'</h2><p>'.nl2br(e($message)).'</p><p><a href="'.e($actionUrl ?: url('/notifications')).'">Open Veyora</a></p><p style="font-size:12px">You received this because email notifications are enabled. <a href="[unsubscribe_url]">Unsubscribe</a></p></body></html>';
            $payload['email_from_name']=config('marketplace.name','Veyora Market');
            if (filled(config('onesignal.email_sender'))) $payload['email_from_address']=config('onesignal.email_sender');
        } else {
            $payload['headings']=['en'=>$title]; $payload['contents']=['en'=>$message];
            $payload['url']=$actionUrl ?: url('/notifications');
        }
        $response=Http::withHeaders(['Authorization'=>'Key '.$apiKey,'Content-Type'=>'application/json'])->timeout(12)->post('https://api.onesignal.com/notifications',$payload);
        if ($response->failed() || !$response->json('id')) {
            Log::warning('OneSignal rejected notification.', ['channel'=>$channel,'status'=>$response->status(),'response'=>$response->json()]);
            return false;
        }
        return true;
    }
}
