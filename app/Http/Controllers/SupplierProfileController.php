<?php
namespace App\Http\Controllers;
use App\Services\SupabaseData;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use RuntimeException;
class SupplierProfileController extends Controller
{
    public function edit(SupabaseData $db): View
    {
        $rows = $db->select('supplier_profiles', ['select'=>'*','id'=>'eq.'.session('supabase.user.id'),'limit'=>1], session('supabase.access_token'));
        return view('supplier.profile', ['profile'=>$rows[0] ?? []]);
    }
    public function save(Request $request, SupabaseData $db): RedirectResponse
    {
        $data = $request->validate([
            'business_name'=>'required|string|max:180',
            'country'=>'required|string|max:100',
            'supplier_type'=>'required|in:local,international',
            'business_email'=>'nullable|email|max:255',
            'phone'=>'required|string|max:30',
            'business_address'=>'nullable|string|max:500',
        ]);
        $token = session('supabase.access_token');
        $id = session('supabase.user.id');
        try {
            $existing = $db->select('supplier_profiles', ['select'=>'id','id'=>'eq.'.$id,'limit'=>1], $token);
            if ($existing) $db->update('supplier_profiles', ['id'=>'eq.'.$id], $data + ['updated_at'=>now()->toIso8601String()], $token);
            else $db->insert('supplier_profiles', ['id'=>$id] + $data, $token);
            return redirect()->route('supplier.dashboard')->with('status','Supplier business profile saved. It will remain pending until reviewed by Veyora Market.');
        } catch (RuntimeException $e) { return back()->withInput()->withErrors(['supplier'=>$e->getMessage()]); }
    }
}
