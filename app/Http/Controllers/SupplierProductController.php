<?php
namespace App\Http\Controllers;
use App\Services\SupabaseData;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use RuntimeException;
class SupplierProductController extends Controller
{
    public function index(SupabaseData $db): View {
        $token=session('supabase.access_token'); $uid=session('supabase.user.id');
        $products=$db->select('products',['select'=>'*','supplier_id'=>'eq.'.$uid,'order'=>'created_at.desc'],$token);
        return view('supplier.products',compact('products'));
    }
    public function create(SupabaseData $db): View { return view('supplier.product-create',['categories'=>$db->select('categories',['select'=>'id,name','order'=>'name.asc'])]); }
    public function store(Request $request,SupabaseData $db): RedirectResponse {
        $data=$request->validate(['name'=>'required|string|max:180','description'=>'nullable|string|max:5000','price'=>'required|numeric|min:0','stock_quantity'=>'required|integer|min:0','category_id'=>'nullable|integer','image_url'=>'nullable|url|max:1000','origin_country'=>'required|string|max:100','shipping_info'=>'nullable|string|max:1000']);
        $slug=Str::slug($data['name']).'-'.Str::lower(Str::random(5));
        try { $db->insert('products',['supplier_id'=>session('supabase.user.id'),'name'=>$data['name'],'slug'=>$slug,'description'=>$data['description']??null,'price'=>$data['price'],'stock_quantity'=>$data['stock_quantity'],'category_id'=>$data['category_id']??null,'image_url'=>$data['image_url']??null,'origin_country'=>$data['origin_country'],'shipping_info'=>$data['shipping_info']??null,'status'=>'draft'],session('supabase.access_token')); return redirect()->route('supplier.products')->with('status','Product saved as draft. Admin approval/publication workflow can be added next.'); }
        catch(RuntimeException $e){return back()->withInput()->withErrors(['product'=>$e->getMessage()]);}
    }
}
