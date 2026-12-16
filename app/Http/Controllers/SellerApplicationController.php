<?php

namespace App\Http\Controllers;

use App\Services\SupabaseData;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class SellerApplicationController extends Controller
{
    public function show(SupabaseData $db): View|RedirectResponse
    {
        $id = (string) session('supabase.user.id');
        $role = (string) session('supabase.profile.role', 'customer');
        if ($role === 'supplier' || $role === 'admin') {
            return redirect()->route('supplier.dashboard');
        }

        $rows = $db->select('supplier_profiles', ['select'=>'*','id'=>'eq.'.$id,'limit'=>1], (string) session('supabase.access_token'));
        $application = $rows[0] ?? [];
        return view('seller.apply', compact('application'));
    }

    public function submit(Request $request, SupabaseData $db): RedirectResponse
    {
        abort_unless(in_array((string) session('supabase.profile.role', 'customer'), ['customer'], true), 403);
        $data = $request->validate([
            'account_type'=>'required|in:individual,business',
            'legal_name'=>'required|string|max:180',
            'business_name'=>'nullable|string|max:180',
            'country'=>'required|string|max:100',
            'supplier_type'=>'required|in:local,international',
            'business_email'=>'nullable|email|max:255',
            'phone'=>'required|string|max:30',
            'business_address'=>'required|string|max:500',
            'business_registration_number'=>'required_if:account_type,business|nullable|string|max:100',
            'identity_document'=>'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'business_document'=>'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        $id = (string) session('supabase.user.id');
        $token = (string) session('supabase.access_token');
        try {
            $existing = $db->select('supplier_profiles', ['select'=>'*','id'=>'eq.'.$id,'limit'=>1], $token);
            $current = $existing[0] ?? [];
            if (($current['verification_status'] ?? '') === 'verified') {
                return redirect()->route('supplier.dashboard')->with('status', 'Your seller account is already verified.');
            }

            $identity = $request->file('identity_document');
            $businessDoc = $request->file('business_document');
            if (!$identity && empty($current['identity_document_path'])) {
                return back()->withInput()->withErrors(['identity_document'=>'Upload a valid identity document before submitting your application.']);
            }
            if ($data['account_type'] === 'business' && !$businessDoc && empty($current['business_document_path'])) {
                return back()->withInput()->withErrors(['business_document'=>'Business applicants must upload a business registration document.']);
            }

            $paths = [];
            if ($identity) $paths['identity_document_path'] = $identity->store('supplier-verification/'.$id, 'local');
            if ($businessDoc) $paths['business_document_path'] = $businessDoc->store('supplier-verification/'.$id, 'local');

            $payload = [
                'account_type'=>$data['account_type'],
                'legal_name'=>$data['legal_name'],
                'business_name'=>trim((string)($data['business_name'] ?? '')) ?: $data['legal_name'],
                'country'=>$data['country'],
                'supplier_type'=>$data['supplier_type'],
                'business_email'=>$data['business_email'] ?? null,
                'phone'=>$data['phone'],
                'business_address'=>$data['business_address'],
                'business_registration_number'=>$data['account_type'] === 'business' ? ($data['business_registration_number'] ?? null) : null,
                'updated_at'=>now()->toIso8601String(),
            ] + $paths;

            if ($existing && ($current['verification_status'] ?? '') === 'rejected') {
                $changed = false;
                foreach ($payload as $key => $value) {
                    if ($key !== 'updated_at' && ($current[$key] ?? null) !== $value) {
                        $changed = true;
                        break;
                    }
                }
                if (!$changed) {
                    return back()->withInput()->withErrors(['application'=>'Please update at least one application detail or upload a replacement document before resubmitting.']);
                }
            }

            if ($existing) {
                $db->update('supplier_profiles', ['id'=>'eq.'.$id], $payload, $token);
            } else {
                $db->insert('supplier_profiles', ['id'=>$id] + $payload + [
                    'verification_status'=>'pending',
                    'verification_submitted_at'=>now()->toIso8601String(),
                ], $token);
            }

            return redirect()->route('seller.application')->with('status', 'Your seller application has been submitted. Veyora will review your details and documents before granting seller access.');
        } catch (RuntimeException $e) {
            report($e);
            return back()->withInput()->withErrors(['application'=>'We could not submit your application. Please try again.']);
        }
    }
}
