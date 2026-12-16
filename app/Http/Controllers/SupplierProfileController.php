<?php

namespace App\Http\Controllers;

use App\Services\SupabaseData;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class SupplierProfileController extends Controller
{
    public function edit(SupabaseData $db): View
    {
        $id = (string) session('supabase.user.id');
        $rows = $db->select('supplier_profiles', ['select'=>'*','id'=>'eq.'.$id,'limit'=>1], session('supabase.access_token'));
        return view('supplier.profile', ['profile'=>$rows[0] ?? []]);
    }

    public function save(Request $request, SupabaseData $db): RedirectResponse
    {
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

        $token = (string) session('supabase.access_token');
        $id = (string) session('supabase.user.id');

        try {
            $existing = $db->select('supplier_profiles', ['select'=>'*','id'=>'eq.'.$id,'limit'=>1], $token);
            $current = $existing[0] ?? [];
            $identity = $request->file('identity_document');
            $businessDoc = $request->file('business_document');

            if (!$identity && empty($current['identity_document_path'])) {
                return back()->withInput()->withErrors(['identity_document'=>'Upload a valid identity document before submitting your profile.']);
            }
            if ($data['account_type'] === 'business' && !$businessDoc && empty($current['business_document_path'])) {
                return back()->withInput()->withErrors(['business_document'=>'Business accounts must upload a business registration document.']);
            }
            if ($data['account_type'] === 'individual') {
                $data['business_registration_number'] = null;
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
                'business_registration_number'=>$data['business_registration_number'] ?? null,
                'updated_at'=>now()->toIso8601String(),
            ] + $paths;

            if ($existing) $db->update('supplier_profiles', ['id'=>'eq.'.$id], $payload, $token);
            else $db->insert('supplier_profiles', ['id'=>$id] + $payload + ['verification_status'=>'pending','verification_submitted_at'=>now()->toIso8601String()], $token);

            return redirect()->route('supplier.dashboard')->with('status','Your verification profile has been submitted. It will remain pending until the Veyora team reviews it.');
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['supplier'=>$e->getMessage()]);
        }
    }

    public function verificationDocument(string $id, string $type, SupabaseData $db)
    {
        abort_unless(in_array($type, ['identity','business'], true), 404);
        $rows = $db->adminSelect('supplier_profiles', ['select'=>'id,identity_document_path,business_document_path','id'=>'eq.'.$id,'limit'=>1]);
        $profile = $rows[0] ?? null;
        abort_unless($profile, 404);
        $column = $type === 'identity' ? 'identity_document_path' : 'business_document_path';
        $path = (string)($profile[$column] ?? '');
        abort_unless($path !== '' && str_starts_with($path, 'supplier-verification/'.$id.'/'), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);
        return Storage::disk('local')->download($path);
    }
}
