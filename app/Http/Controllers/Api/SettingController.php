<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function index()
    {
        $settings = settings();
        $payload = [
                'app_name' => $settings['app_name'] ?? 'DarziDesk',
                'currency_symbol' => $settings['CURRENCY_SYMBOL'] ?? '₹',
                'currency' => $settings['currency'] ?? 'INR',
                'company_name' => $settings['company_name'] ?? '',
                'company_email' => $settings['company_email'] ?? '',
                'company_phone' => $settings['company_phone'] ?? '',
                'company_address' => $settings['company_address'] ?? '',
                'invoice_footer_title' => $settings['invoice_footer_title'] ?? '',
                'invoice_footer_notes' => $settings['invoice_footer_notes'] ?? '',
        ];

        return response()->json([
            'success' => true,
            'settings' => $payload,
            'data' => $payload,
            'currency_symbol' => $payload['currency_symbol'],
        ]);
    }

    /** Shop-level keys the app may change. Payment keys, SMTP, etc. are never writable here. */
    private const WRITABLE_KEYS = [
        'app_name', 'CURRENCY_SYMBOL', 'currency', 'company_name', 'company_email',
        'company_phone', 'company_address', 'invoice_footer_title', 'invoice_footer_notes',
    ];

    public function store(Request $request)
    {
        if (!in_array($request->user()->type, ['owner', 'manager'], true)) {
            return response()->json(['success' => false, 'message' => 'Only the shop owner or a manager can change settings.'], 403);
        }

        $post = $request->only(self::WRITABLE_KEYS);
        foreach ($post as $key => $value) {
            Setting::updateOrCreate(
                ['name' => $key, 'parent_id' => parentId()],
                ['value' => $value]
            );
        }
        clearSettingsCache();

        return response()->json(['success' => true, 'message' => 'Settings updated successfully']);
    }
}
