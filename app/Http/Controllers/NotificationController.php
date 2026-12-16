<?php

namespace App\Http\Controllers;

use App\Services\SupabaseData;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use RuntimeException;

class NotificationController extends Controller
{
    private function userId(): string { return (string) session('supabase.user.id'); }
    private function token(): string { return (string) session('supabase.access_token'); }

    public function index(SupabaseData $db): View
    {
        $notifications=$db->select('user_notifications',['select'=>'id,title,message,type,action_url,is_read,created_at','user_id'=>'eq.'.$this->userId(),'order'=>'created_at.desc','limit'=>100],$this->token());
        $rows=$db->select('user_notification_preferences',['select'=>'email_enabled,push_enabled,marketing_email_enabled','user_id'=>'eq.'.$this->userId(),'limit'=>1],$this->token());
        $preferences=$rows[0] ?? ['email_enabled'=>false,'push_enabled'=>false,'marketing_email_enabled'=>false];
        return view('notifications.index',compact('notifications','preferences'));
    }

    public function updatePreferences(Request $request,SupabaseData $db): RedirectResponse
    {
        $request->validate(['email_enabled'=>'nullable|boolean','push_enabled'=>'nullable|boolean','marketing_email_enabled'=>'nullable|boolean']);
        $email=(string)session('supabase.user.email','');
        $verified=session('supabase.user.email_confirmed_at') || session('supabase.user.confirmed_at');
        if ($request->boolean('email_enabled') && (!$verified || !filter_var($email,FILTER_VALIDATE_EMAIL))) return back()->withErrors(['email_enabled'=>'Verify your account email before enabling email notifications.']);
        try {
            $existing=$db->select('user_notification_preferences',['select'=>'user_id,email_enabled,push_enabled','user_id'=>'eq.'.$this->userId(),'limit'=>1],$this->token());
            $current=$existing[0] ?? [];
            if ($request->boolean('push_enabled') && empty($current['push_enabled']) && ! $request->session()->get('veyora_push_permission',false)) return back()->withErrors(['push_enabled'=>'Enable browser permission on this device before saving push notifications.']);
            $payload=['user_id'=>$this->userId(),'email_enabled'=>$request->boolean('email_enabled'),'push_enabled'=>$request->boolean('push_enabled'),'marketing_email_enabled'=>$request->boolean('marketing_email_enabled'),'updated_at'=>now()->toIso8601String()];
            if ($existing) $db->update('user_notification_preferences',['user_id'=>'eq.'.$this->userId()],$payload,$this->token());
            else $db->insert('user_notification_preferences',$payload,$this->token());
            return back()->with('status','Your notification preferences have been saved.');
        } catch (RuntimeException $e) { report($e); return back()->withErrors(['notifications'=>'We could not save your notification preferences. Please try again.']); }
    }

    public function confirmPushPermission(Request $request): RedirectResponse
    {
        $request->validate(['granted'=>'required|boolean']);
        $request->session()->put('veyora_push_permission',$request->boolean('granted'));
        return back();
    }


    public function testPush(Request $request, SupabaseData $db): JsonResponse
    {
        $preferences = $db->select('user_notification_preferences', [
            'select'=>'push_enabled','user_id'=>'eq.'.$this->userId(),'limit'=>1,
        ], $this->token());
        if (empty($preferences[0]['push_enabled'])) {
            return response()->json(['ok'=>false,'message'=>'Save and enable browser notifications first.'], 422);
        }
        $appId = (string) config('onesignal.app_id');
        $apiKey = (string) config('onesignal.rest_api_key');
        if ($appId === '' || $apiKey === '') {
            return response()->json(['ok'=>false,'message'=>'The notification delivery service is not fully configured.'], 503);
        }
        try {
            $response = Http::withHeaders(['Authorization'=>'Key '.$apiKey,'Content-Type'=>'application/json'])
                ->timeout(12)->post('https://api.onesignal.com/notifications', [
                    'app_id'=>$appId,
                    'include_aliases'=>['external_id'=>[$this->userId()]],
                    'target_channel'=>'push',
                    'headings'=>['en'=>'Veyora notifications are working'],
                    'contents'=>['en'=>'You are all set. Important marketplace updates can now reach this device.'],
                    'url'=>route('notifications.index'),
                    'name'=>'Veyora notification test',
                ]);
            if ($response->failed()) {
                return response()->json(['ok'=>false,'message'=>'The notification provider rejected the test. Please check your browser subscription and try again.'], 502);
            }
            $recipients = (int) $response->json('recipients', 0);
            if ($recipients < 1) {
                return response()->json(['ok'=>false,'message'=>'Your browser permission is saved, but no active push subscription was found for this account on this device. Re-enable notifications and try again.'], 422);
            }
            return response()->json(['ok'=>true,'message'=>'Test notification sent successfully to '.$recipients.' device(s).']);
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['ok'=>false,'message'=>'We could not send the test notification. Please try again shortly.'], 502);
        }
    }

    public function markRead(string $id,SupabaseData $db): RedirectResponse
    {
        $db->update('user_notifications',['id'=>'eq.'.$id,'user_id'=>'eq.'.$this->userId()],['is_read'=>true],$this->token());
        return back()->with('status','Notification marked as read.');
    }

    public function markAllRead(SupabaseData $db): RedirectResponse
    {
        $db->update('user_notifications',['user_id'=>'eq.'.$this->userId(),'is_read'=>'eq.false'],['is_read'=>true],$this->token());
        return back()->with('status','All notifications marked as read.');
    }
}
