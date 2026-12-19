<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\ProductionStage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PublicOrderTrackingController extends Controller
{
    /**
     * Public tracking is keyed ONLY by the unguessable tracking_token. Sequential
     * order numbers / ids are never accepted, so other shops' orders (and their
     * customers' names) cannot be enumerated.
     */
    public function track($token = null)
    {
        if (Auth::check() && Auth::user()->type == 'customer') {
            return redirect()->route('customer.track', ['token' => $token]);
        }

        $order = null;
        $searchError = null;

        if (!empty($token)) {
            $order = $this->findByToken($token, ['customers', 'clothTypes', 'productionStage', 'invoices']);

            if (!$order) {
                $searchError = __('No tailoring order found for this tracking code.');
            }
        }

        $allStages = ProductionStage::orderBy('order_index', 'asc')->get();

        return view('order.track', compact('order', 'allStages', 'token', 'searchError'));
    }

    public function search(Request $request)
    {
        $request->validate([
            'order_query' => 'required|string|max:100',
        ]);

        return redirect()->route('track.order', ['token' => trim($request->order_query)]);
    }

    public function qrReceipt($token)
    {
        $order = $this->findByToken($token, ['customers', 'clothTypes', 'invoices']);
        abort_if(!$order, 404);

        $trackingUrl = route('track.order', ['token' => $order->tracking_token]);

        return view('order.qr_receipt', compact('order', 'trackingUrl'));
    }

    private function findByToken($token, array $with = [])
    {
        $token = trim((string) $token);
        if ($token === '' || strlen($token) > 100) {
            return null;
        }

        return Order::where('tracking_token', $token)->with($with)->first();
    }
}
