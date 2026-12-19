<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class Msg91Service
{
    protected ?string $authKey;
    protected ?string $widgetId;
    protected ?string $widgetToken;
    protected ?string $templateId;
    protected ?string $senderId;
    protected bool $testMode;

    public function __construct()
    {
        $this->authKey = config('services.msg91.auth_key');
        $this->widgetId = config('services.msg91.widget_id');
        $this->widgetToken = config('services.msg91.widget_token');
        $this->templateId = config('services.msg91.template_id');
        $this->senderId = config('services.msg91.sender_id');
        $this->testMode = (bool) config('services.msg91.test_mode', false) && !app()->isProduction();
    }

    public function isWidgetConfigured(): bool
    {
        return !empty($this->widgetId) && (!empty($this->widgetToken) || !empty($this->authKey));
    }

    /**
     * Normalize phone number to E.164 digits without leading '+'.
     * Assumes Indian (+91) for 10-digit numbers.
     */
    public function formatPhoneNumber(string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', $phone) ?? '';
        if (strlen($digits) === 10) {
            return '91' . $digits;
        }
        return $digits;
    }

    /**
     * Last 10 digits for tolerant matching across stored formats (+91..., 91..., 10-digit).
     */
    public function phoneLookupKey(string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', $phone) ?? '';
        return strlen($digits) > 10 ? substr($digits, -10) : $digits;
    }

    protected function cacheKey(string $formattedPhone): string
    {
        return 'phone_otp_' . $formattedPhone;
    }

    /**
     * Send an OTP to the given phone number via MSG91 Widget API (fallback: template API).
     */
    public function sendOtp(string $phone, int $expiryMinutes = 10): array
    {
        $formattedPhone = $this->formatPhoneNumber($phone);

        if (strlen($formattedPhone) < 10 || strlen($formattedPhone) > 15) {
            return [
                'success' => false,
                'message' => 'Please enter a valid mobile number.',
            ];
        }

        if ($this->testMode) {
            $reqId = 'test-req-' . bin2hex(random_bytes(6));
            Cache::put($this->cacheKey($formattedPhone), [
                'otp' => '123456',
                'req_id' => $reqId,
            ], now()->addMinutes($expiryMinutes));

            return [
                'success' => true,
                'message' => 'Verification code sent (test mode).',
                'phone_number' => $formattedPhone,
                'req_id' => $reqId,
                'test_mode' => true,
            ];
        }

        if ($this->isWidgetConfigured()) {
            $widgetResult = $this->sendWidgetOtp($formattedPhone, $expiryMinutes);
            if ($widgetResult['success']) {
                return $widgetResult;
            }
            if (!empty($this->authKey) && !empty($this->templateId)) {
                Log::info('MSG91 widget failed, falling back to template OTP', [
                    'phone_suffix' => substr($formattedPhone, -4),
                ]);
                return $this->sendTemplateOtp($formattedPhone, $expiryMinutes);
            }
            return $widgetResult;
        }

        if (!empty($this->authKey) && !empty($this->templateId)) {
            return $this->sendTemplateOtp($formattedPhone, $expiryMinutes);
        }

        return [
            'success' => false,
            'message' => 'SMS OTP service is not configured.',
        ];
    }

    protected function sendWidgetOtp(string $formattedPhone, int $expiryMinutes): array
    {
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
        if (!empty($this->authKey)) {
            $headers['authkey'] = $this->authKey;
        }

        $payload = [
            'widgetId' => $this->widgetId,
            'tokenAuth' => !empty($this->widgetToken) ? $this->widgetToken : $this->authKey,
            'identifier' => $formattedPhone,
        ];

        try {
            $response = Http::withHeaders($headers)
                ->timeout(15)
                ->post('https://control.msg91.com/api/v5/widget/sendOtpMobile', $payload);

            $body = $response->json() ?? [];

            if (!$response->successful() || (isset($body['type']) && strtolower($body['type']) === 'error' && !isset($body['code']))) {
                $fallback = Http::withHeaders($headers)
                    ->timeout(12)
                    ->post('https://api.msg91.com/api/v5/widget/sendOtp', $payload);
                $fallbackBody = $fallback->json() ?? [];
                $fallbackOk = $fallback->successful() && (
                    (isset($fallbackBody['type']) && strtolower($fallbackBody['type']) === 'success') ||
                    (isset($fallbackBody['status']) && strtolower($fallbackBody['status']) === 'success') ||
                    isset($fallbackBody['reqId']) ||
                    isset($fallbackBody['messageId'])
                );
                if ($fallbackOk) {
                    $response = $fallback;
                    $body = $fallbackBody;
                }
            }

            $isSuccess = $response->successful() && (
                (isset($body['type']) && strtolower($body['type']) === 'success') ||
                (isset($body['status']) && strtolower($body['status']) === 'success') ||
                isset($body['reqId']) ||
                isset($body['messageId'])
            );

            if ($isSuccess) {
                $reqId = $body['reqId'] ?? $body['messageId'] ?? $body['request_id'] ?? null;
                if (empty($reqId) && !empty($body['message']) && is_string($body['message']) && !str_contains($body['message'], ' ')) {
                    $reqId = $body['message'];
                }
                Cache::put($this->cacheKey($formattedPhone), [
                    'otp' => null,
                    'req_id' => $reqId,
                ], now()->addMinutes($expiryMinutes));

                Log::info('MSG91 widget sendOtp succeeded', [
                    'phone_suffix' => substr($formattedPhone, -4),
                    'req_id' => $reqId,
                ]);

                return [
                    'success' => true,
                    'message' => 'Verification code sent to your mobile number.',
                    'phone_number' => $formattedPhone,
                    'req_id' => $reqId,
                    'test_mode' => false,
                    'channel' => 'widget',
                ];
            }

            Log::warning('MSG91 widget sendOtp failed', [
                'phone_suffix' => substr($formattedPhone, -4),
                'status' => $response->status(),
                'type' => $body['type'] ?? null,
                'code' => $body['code'] ?? null,
                'message' => $body['message'] ?? $body['msg'] ?? null,
            ]);

            return [
                'success' => false,
                'message' => $body['message'] ?? $body['msg'] ?? 'Could not send OTP. Please try again.',
            ];
        } catch (\Throwable $e) {
            Log::error('MSG91 widget sendOtp exception: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Could not connect to SMS service. Please try again.',
            ];
        }
    }

    protected function sendTemplateOtp(string $formattedPhone, int $expiryMinutes): array
    {
        $otp = sprintf('%06d', random_int(100000, 999999));
        $queryParams = [
            'template_id' => $this->templateId,
            'mobile' => $formattedPhone,
            'authkey' => $this->authKey,
            'otp' => $otp,
            'otp_length' => 6,
            'otp_expiry' => $expiryMinutes,
        ];
        // Omit placeholder/unapproved DDLJOY sender override so MSG91 uses the template's DLT sender.
        if (!empty($this->senderId) && strtoupper($this->senderId) !== 'DDLJOY') {
            $queryParams['sender'] = $this->senderId;
        }

        try {
            $response = Http::withHeaders([
                'authkey' => $this->authKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->timeout(12)->post('https://control.msg91.com/api/v5/otp?' . http_build_query($queryParams), [
                'OTP' => $otp,
                'otp' => $otp,
            ]);

            $body = $response->json() ?? [];
            if ($response->successful() && isset($body['type']) && strtolower($body['type']) === 'success') {
                $reqId = $body['request_id'] ?? null;
                Cache::put($this->cacheKey($formattedPhone), [
                    'otp' => $otp,
                    'req_id' => $reqId,
                ], now()->addMinutes($expiryMinutes));

                Log::info('MSG91 template sendOtp succeeded', [
                    'phone_suffix' => substr($formattedPhone, -4),
                    'req_id' => $reqId,
                ]);

                return [
                    'success' => true,
                    'message' => 'Verification code sent to your mobile number.',
                    'phone_number' => $formattedPhone,
                    'req_id' => $reqId,
                    'test_mode' => false,
                    'channel' => 'template',
                ];
            }

            Log::warning('MSG91 template sendOtp failed', [
                'phone_suffix' => substr($formattedPhone, -4),
                'status' => $response->status(),
                'type' => $body['type'] ?? null,
                'code' => $body['code'] ?? null,
                'message' => $body['message'] ?? $body['msg'] ?? null,
            ]);

            return [
                'success' => false,
                'message' => $body['message'] ?? $body['msg'] ?? 'Could not send OTP. Please try again.',
            ];
        } catch (\Throwable $e) {
            Log::error('MSG91 template sendOtp exception: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Could not connect to SMS service. Please try again.',
            ];
        }
    }

    /**
     * Verify an OTP for the given phone number.
     */
    public function verifyOtp(string $phone, string $otp, ?string $reqId = null): array
    {
        $formattedPhone = $this->formatPhoneNumber($phone);
        $otp = trim($otp);

        if (strlen($otp) < 4 || strlen($otp) > 8) {
            return [
                'success' => false,
                'message' => 'Please enter a valid OTP code.',
            ];
        }

        $cached = Cache::get($this->cacheKey($formattedPhone));

        if ($this->testMode && $otp === '123456') {
            Cache::forget($this->cacheKey($formattedPhone));
            return [
                'success' => true,
                'message' => 'Phone number verified successfully.',
            ];
        }

        if (is_array($cached) && !empty($cached['otp']) && hash_equals((string) $cached['otp'], $otp)) {
            Cache::forget($this->cacheKey($formattedPhone));
            return [
                'success' => true,
                'message' => 'Phone number verified successfully.',
            ];
        }

        $activeReqId = $reqId ?: (is_array($cached) ? ($cached['req_id'] ?? null) : null);

        if ($this->isWidgetConfigured() && !empty($activeReqId)) {
            $headers = [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ];
            if (!empty($this->authKey)) {
                $headers['authkey'] = $this->authKey;
            }

            $payload = [
                'widgetId' => $this->widgetId,
                'tokenAuth' => !empty($this->widgetToken) ? $this->widgetToken : $this->authKey,
                'reqId' => $activeReqId,
                'otp' => $otp,
            ];

            try {
                $response = Http::withHeaders($headers)
                    ->timeout(12)
                    ->post('https://control.msg91.com/api/v5/widget/verifyOtp', $payload);

                $body = $response->json() ?? [];
                if (!$response->successful() || (isset($body['type']) && strtolower($body['type']) === 'error' && !isset($body['code']))) {
                    $fallback = Http::withHeaders($headers)
                        ->timeout(12)
                        ->post('https://api.msg91.com/api/v5/widget/verifyOtp', $payload);
                    if ($fallback->successful()) {
                        $response = $fallback;
                        $body = $fallback->json() ?? [];
                    }
                }

                if ($response->successful() && isset($body['type']) && strtolower($body['type']) === 'success') {
                    Cache::forget($this->cacheKey($formattedPhone));
                    return [
                        'success' => true,
                        'message' => 'Phone number verified successfully.',
                    ];
                }

                return [
                    'success' => false,
                    'message' => $body['message'] ?? $body['msg'] ?? 'Invalid or expired OTP code.',
                ];
            } catch (\Throwable $e) {
                Log::error('MSG91 widget verifyOtp exception: ' . $e->getMessage());
                return [
                    'success' => false,
                    'message' => 'Could not verify OTP right now. Please try again.',
                ];
            }
        }

        return [
            'success' => false,
            'message' => 'Invalid or expired OTP code.',
        ];
    }

    /**
     * Verify a JWT access token issued by MSG91's client-side SendOTP SDK.
     * Official spec: POST https://control.msg91.com/api/v5/widget/verifyAccessToken
     * with JSON body {authkey, access-token} and Content-Type/Accept headers only.
     */
    public function verifyAccessToken(string $accessToken): array
    {
        if (empty($this->authKey)) {
            return [
                'success' => false,
                'message' => 'MSG91 auth key is not configured on the server.',
            ];
        }

        try {
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->timeout(15)->post('https://control.msg91.com/api/v5/widget/verifyAccessToken', [
                'authkey' => $this->authKey,
                'access-token' => $accessToken,
            ]);

            $body = $response->json() ?? [];
            $isSuccess = $response->successful() && (
                (isset($body['type']) && strtolower($body['type']) === 'success') ||
                isset($body['data']['identifier']) ||
                isset($body['identifier']) ||
                isset($body['data']['mobile']) ||
                isset($body['mobile'])
            );

            if ($isSuccess) {
                $identifier = $body['data']['identifier']
                    ?? $body['identifier']
                    ?? $body['data']['mobile']
                    ?? $body['mobile']
                    ?? (is_string($body['message'] ?? null) ? $body['message'] : null);

                return [
                    'success' => true,
                    'identifier' => $identifier,
                    'message' => 'Phone number verified successfully.',
                ];
            }

            Log::warning('MSG91 verifyAccessToken failed', [
                'status' => $response->status(),
                'type' => $body['type'] ?? null,
                'code' => $body['code'] ?? null,
                'message' => $body['message'] ?? null,
            ]);

            return [
                'success' => false,
                'message' => $body['message'] ?? 'Could not verify OTP token with MSG91.',
            ];
        } catch (\Throwable $e) {
            Log::error('MSG91 verifyAccessToken exception: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Could not verify OTP token right now. Please try again.',
            ];
        }
    }
}
