<?php

namespace App\Http\Controllers;

use App\Services\MarketCurrency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class MarketController extends Controller
{
    public function update(Request $request, MarketCurrency $markets): RedirectResponse
    {
        $data = $request->validate([
            'country' => ['required', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/'],
        ]);

        try {
            $country = $markets->country($data['country']);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['market' => $exception->getMessage()]);
        }

        session([
            'veyora.market.country' => $country['code'],
            'veyora.market.currency' => $country['currency'],
        ]);

        return back()->with('status', 'Your Veyora shopping market is now set to '.$country['name'].'.');
    }
}
