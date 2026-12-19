<?php

namespace App\Services;

/**
 * Thin wrapper over the Razorpay SDK for a shop's own account, so it can be swapped out in
 * tests (bind a fake with app()->instance(RazorpayGateway::class, ...)) and nothing goes online.
 */
class RazorpayGateway
{
    /**
     * Create a Payment Link. $payload follows https://razorpay.com/docs/api/payments/payment-links/create-standard
     *
     * @return array the link entity (id, short_url, status, amount, currency, reference_id, ...)
     */
    public function createPaymentLink(string $keyId, string $keySecret, array $payload): array
    {
        // The SDK keeps credentials in static properties: always construct right before the call.
        $api = new \Razorpay\Api\Api($keyId, $keySecret);

        return $api->paymentLink->create($payload)->toArray();
    }
}
