<?php

namespace App\Http\Controllers;

use App\Services\SupabaseData;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function index(SupabaseData $db): View
    {
        $orders = $db->select('orders', ['select'=>'id,order_number,status,payment_status,payment_authorization_url,currency,total,created_at','customer_id'=>'eq.'.(string) session('supabase.user.id'),'order'=>'created_at.desc','limit'=>50], (string) session('supabase.access_token'));
        $stats = [
            'orders'=>count($orders),
            'awaiting_payment'=>count(array_filter($orders, fn($order) => ($order['payment_status'] ?? '') !== 'paid')),
            'in_progress'=>count(array_filter($orders, fn($order) => in_array(($order['status'] ?? ''), ['processing','shipped'], true))),
            'delivered'=>count(array_filter($orders, fn($order) => ($order['status'] ?? '') === 'delivered')),
        ];
        return view('customer.dashboard', compact('orders','stats'));
    }
}
