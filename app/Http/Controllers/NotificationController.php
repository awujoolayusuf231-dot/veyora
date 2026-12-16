<?php

namespace App\Http\Controllers;

use App\Services\SupabaseData;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Services\NotificationService;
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
        session(['notification_unread_count'=>count(array_filter($notifications, fn($item) => empty($item['is_read'])))]);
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

    public function testNotification(NotificationService $notifications): JsonResponse
    {
        $result = $notifications->sendTest($this->userId());
        $success = (bool)($result['in_app'] ?? false);
        return response()->json([
            'success'=>$success,
            'channels'=>['in_app'=>$success,'push'=>$result['push'] ?? null,'email'=>$result['email'] ?? null],
            'message'=>$success ? 'A test alert has been added to your Veyora inbox.' : 'We could not create a test alert. Please try again.',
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
