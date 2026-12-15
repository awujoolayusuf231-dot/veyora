<?php

namespace App\Http\Controllers;

use App\Services\SupabaseData;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function index(SupabaseData $db): View
    {
        $orders = $db->select('orders', ['select'=>'id,order_number,status,payment_status,currency,total,created_at','order'=>'created_at.desc','limit'=>50], (string) session('supabase.access_token'));
        return view('customer.dashboard', compact('orders'));
    }
}
