<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Measurement;
use App\Models\User;
use Illuminate\Http\Request;

class CustomerProfileController extends Controller
{
    /**
     * $id is the customer's user id (orders.customer_id / measurements.customer reference users.id).
     */
    public function show($id)
    {
        $parentId = parentId();

        $customer = User::where('type', 'customer')
            ->where('parent_id', $parentId)
            ->findOrFail($id);

        $profile = Customer::where('parent_id', $parentId)->where('user_id', $customer->id)->first();

        $orders = Order::where('parent_id', $parentId)
            ->where('customer_id', $customer->id)
            ->latest()
            ->get();

        // Flatten every saved measurement record into title/value cards.
        $measurements = collect();
        $records = Measurement::where('parent_id', $parentId)
            ->where('customer', $customer->id)
            ->latest()
            ->get();
        foreach ($records as $record) {
            $details = is_array($record->measurement_detail)
                ? $record->measurement_detail
                : (json_decode((string) $record->measurement_detail, true) ?: []);
            $prefix = $record->clothTypes ? $record->clothTypes->title . ' - ' : '';
            foreach ($details as $key => $detail) {
                if (is_array($detail)) {
                    $title = $detail['type'] ?? $key;
                    $value = trim(($detail['measurement'] ?? '') . ' ' . ($detail['unit'] ?? ''));
                } else {
                    $title = $key;
                    $value = $detail;
                }
                $measurements->push((object) [
                    'title' => $prefix . $title,
                    'value' => $value !== '' ? $value : null,
                ]);
            }
        }

        return view('customer.show', compact('customer', 'profile', 'orders', 'measurements'));
    }
}
