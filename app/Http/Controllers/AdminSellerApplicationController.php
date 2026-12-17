<?php

namespace App\Http\Controllers;

use App\Services\SupabaseData;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class AdminSellerApplicationController extends Controller
{
    public function review(Request $request, string $id, SupabaseData $db, \App\Services\NotificationService $notifications): RedirectResponse
    {
        $data = $request->validate([
            'verification_status'=>'required|in:verified,rejected,pending',
            'verification_notes'=>'nullable|string|max:2000',
        ]);

        try {
            $rows = $db->adminSelect('supplier_profiles', [
                'select'=>'id,account_type,legal_name,phone,business_address,identity_document_path,business_document_path,verification_status',
                'id'=>'eq.'.$id,
                'limit'=>1,
            ]);
            $application = $rows[0] ?? null;
            abort_unless($application, 404);

            $status = $data['verification_status'];
            if ($status === 'verified') {
                $identityPath = (string)($application['identity_document_path'] ?? '');
                $businessPath = (string)($application['business_document_path'] ?? '');
                if (empty($application['legal_name']) || empty($application['phone']) || empty($application['business_address'])) {
                    return back()->withErrors(['admin'=>'The application is missing required legal name, phone or operating address details.']);
                }
                if (!$identityPath || !str_starts_with($identityPath, 'supplier-verification/'.$id.'/') || !Storage::disk('local')->exists($identityPath)) {
                    return back()->withErrors(['admin'=>'A valid private identity document is required before approval.']);
                }
                if (($application['account_type'] ?? 'business') === 'business'
                    && (!$businessPath || !str_starts_with($businessPath, 'supplier-verification/'.$id.'/') || !Storage::disk('local')->exists($businessPath))) {
                    return back()->withErrors(['admin'=>'A valid private business registration document is required before approval.']);
                }

                // Grant the seller role only after an administrator has explicitly approved
                // a complete application. Customer-submitted fields never control this role.
                $profiles = $db->adminSelect('profiles', ['select'=>'id,role','id'=>'eq.'.$id,'limit'=>1]);
                $account = $profiles[0] ?? null;
                abort_unless($account, 404);
                if (($account['role'] ?? 'customer') !== 'admin') {
                    $db->adminUpdate('profiles', ['id'=>'eq.'.$id], ['role'=>'supplier']);
                }
            } elseif ($status === 'rejected') {
                $profiles = $db->adminSelect('profiles', ['select'=>'id,role','id'=>'eq.'.$id,'limit'=>1]);
                $account = $profiles[0] ?? null;
                if ($account && ($account['role'] ?? '') === 'supplier') {
                    $db->adminUpdate('profiles', ['id'=>'eq.'.$id], ['role'=>'customer']);
                }
            }

            $db->adminUpdate('supplier_profiles', ['id'=>'eq.'.$id], [
                'verification_status'=>$status,
                'verification_notes'=>$data['verification_notes'] ?? null,
                'verification_reviewed_at'=>in_array($status, ['verified','rejected'], true) ? now()->toIso8601String() : null,
                'verification_reviewed_by'=>in_array($status, ['verified','rejected'], true) ? session('supabase.user.id') : null,
                'updated_at'=>now()->toIso8601String(),
            ]);

            $notifications->notify(
                $id,
                $status === 'verified' ? 'Seller application approved' : 'Seller application update',
                $status === 'verified'
                    ? 'Your Veyora seller application has been approved. Seller tools are now available in your account.'
                    : ($status === 'rejected'
                        ? ('Your seller application needs attention. '.($data['verification_notes'] ?? 'Please review the feedback and contact support if you need help.'))
                        : 'Your seller application status has been updated.'),
                'supplier',
                $status === 'verified' ? route('supplier.dashboard') : route('seller.application'),
                'seller-application:'.$id.':'.($application['verification_status'] ?? '').':'.$status
            );

            return back()->with('status', $status === 'verified'
                ? 'Seller application approved. Seller access has been granted.'
                : 'Seller application decision saved.');
        } catch (RuntimeException $e) {
            report($e);
            return back()->withErrors(['admin'=>'The application decision could not be saved. Please retry or inspect the Supabase connection.']);
        }
    }
}
