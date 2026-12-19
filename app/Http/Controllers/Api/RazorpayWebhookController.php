<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\InvoicePaymentLinks;
use Illuminate\Http\Request;

/**
 * Public Razorpay webhook for a shop's own Razorpay account:
 * POST /api/webhooks/razorpay/{shop}  (X-Razorpay-Signature = HMAC-SHA256(raw body, shop's webhook secret)).
 */
class RazorpayWebhookController extends Controller
{
    public function handle(Request $request, $shop)
    {
        if (!ctype_digit((string) $shop)) {
            return response()->json(['success' => false, 'message' => 'Not found.'], 404);
        }

        [$status, $payload] = InvoicePaymentLinks::handleWebhook(
            (int) $shop,
            (string) $request->getContent(),
            $request->header('X-Razorpay-Signature')
        );

        return response()->json($payload, $status);
    }
}
