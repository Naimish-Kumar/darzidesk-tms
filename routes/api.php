<?php

use App\Http\Controllers\Api\DashboardController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

Route::post('/social-login', function (Request $request) {
    $request->validate([
        'provider' => 'required|string|in:google,apple',
        'id_token' => 'required|string',
        'name' => 'nullable|string',
    ]);

    // Never trust the email sent by the client: it must come from a verified provider token.
    $identity = \App\Services\SocialTokenVerifier::verify($request->provider, $request->id_token);
    if (!$identity) {
        return response()->json([
            'success' => false,
            'message' => 'Could not verify your sign-in with ' . ucfirst($request->provider) . '. Please try again.',
        ], 401);
    }
    $email = $identity['email'];

    $user = User::where('email', $email)->first();

    if (!$user) {
        $nameParts = explode('@', $email);
        $userType = in_array($request->type, ['owner', 'customer']) ? $request->type : 'owner';
        $user = User::create([
            'name' => !empty($request->name) ? $request->name : ($identity['name'] ?? ucfirst($nameParts[0])),
            'email' => $email,
            'password' => Hash::make(Str::random(16)),
            'type' => $userType,
            'lang' => 'en',
            'parent_id' => 1,
        ]);
        $user->parent_id = $user->id;
        $user->save();
    }

    if (in_array($user->type, ['super admin'], true)) {
        return response()->json(['success' => false, 'message' => 'Please sign in to this account with your password.'], 403);
    }

    if (isset($user->is_active) && $user->is_active == 0) {
        return response()->json([
            'success' => false,
            'message' => 'Your account is temporarily inactive. Please contact administrator.',
        ], 403);
    }

    $deviceName = $request->device_name ?? 'mobile_app';
    $token = $user->createToken($deviceName)->plainTextToken;

    $profileUrl = !empty($user->profile) ? asset('/storage/upload/profile/' . $user->profile) : null;

    return response()->json([
        'success' => true,
        'token' => $token,
        'message' => 'Social sign-in successful',
        'user' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone_number' => $user->phone_number,
            'type' => $user->type,
            'profile' => $profileUrl,
            'profile_photo_url' => $profileUrl,
            'lang' => $user->lang ?? 'en',
            'parent_id' => $user->parent_id ?? 1,
            'role' => $user->apiRoleName(),
            'permissions' => $user->apiPermissionNames(),
            'is_worker' => $user->isWorker(),
        ]
    ]);
})->middleware('throttle:10,1');

Route::post('/login', function (Request $request) {
    $request->validate([
        'email' => 'required|email',
        'password' => 'required',
    ]);

    $user = User::where('email', $request->email)->first();

    if (! $user || ! Hash::check($request->password, $user->password)) {
        return response()->json([
            'success' => false,
            'message' => 'The provided credentials do not match our records.',
            'errors' => ['email' => ['Invalid email or password.']]
        ], 422);
    }

    if (isset($user->is_active) && $user->is_active == 0) {
        return response()->json([
            'success' => false,
            'message' => 'Your account is temporarily inactive. Please contact administrator.',
        ], 403);
    }

    $deviceName = $request->device_name ?? 'web_client';
    $token = $user->createToken($deviceName)->plainTextToken;

    $profileUrl = !empty($user->profile) ? asset('/storage/upload/profile/' . $user->profile) : null;

    return response()->json([
        'success' => true,
        'token' => $token,
        'message' => 'Login successful',
        'user' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone_number' => $user->phone_number,
            'type' => $user->type,
            'profile' => $profileUrl,
            'profile_photo_url' => $profileUrl,
            'lang' => $user->lang ?? 'en',
            'parent_id' => $user->parent_id ?? 1,
            'created_at' => $user->created_at,
            'role' => $user->apiRoleName(),
            'permissions' => $user->apiPermissionNames(),
            'is_worker' => $user->isWorker(),
        ]
    ]);
})->middleware('throttle:10,1');

Route::post('/register', function (Request $request) {
    $request->validate([
        'name' => 'required|string|max:255',
        'email' => 'required|string|email|max:255|unique:users',
        'password' => 'required|string|min:8|confirmed',
    ]);

    // Public sign-up only ever creates shop owners. Customers use /register/customer.
    $type = 'owner';
    $user = User::create([
        'name' => $request->name,
        'email' => $request->email,
        'password' => Hash::make($request->password),
        'type' => $type,
        'phone_number' => $request->phone_number ?? null,
        'parent_id' => 1,
        'lang' => 'en',
        'email_verified_at' => now(),
    ]);

    $deviceName = $request->device_name ?? 'web_client';
    $token = $user->createToken($deviceName)->plainTextToken;

    return response()->json([
        'success' => true,
        'token' => $token,
        'message' => 'Registration successful',
        'user' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone_number' => $user->phone_number,
            'type' => $user->type,
            'profile' => null,
            'profile_photo_url' => null,
            'lang' => $user->lang ?? 'en',
            'parent_id' => $user->parent_id ?? 1,
            'created_at' => $user->created_at,
            'role' => $user->apiRoleName(),
            'permissions' => $user->apiPermissionNames(),
            'is_worker' => $user->isWorker(),
        ]
    ]);
})->middleware('throttle:5,1');

Route::post('/forgot-password', function (Request $request) {
    $request->validate(['email' => 'required|email']);
    $user = User::where('email', $request->email)->first();
    if (!$user) {
        return response()->json(['success' => false, 'message' => 'Email address not found'], 404);
    }

    $token = (string) random_int(100000, 999999);
    try {
        DB::table('password_resets')->updateOrInsert(
            ['email' => $user->email],
            ['token' => Hash::make($token), 'created_at' => now()]
        );
    } catch (\Throwable $e) {
        // Fallback for newer Laravel schema password_reset_tokens table
        try {
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $user->email],
                ['token' => Hash::make($token), 'created_at' => now()]
            );
        } catch (\Throwable $e2) {}
    }

    try {
        Mail::to($user->email)->send(new \App\Mail\PasswordResetMail($token, $user));
        $emailSent = true;
    } catch (\Throwable $e) {
        \Log::error('SMTP Mail send failed for ' . $user->email . ': ' . $e->getMessage());
        $emailSent = false;
    }

    return response()->json([
        'success' => true,
        'message' => 'Password reset OTP code sent to ' . $user->email,
        'email_sent' => $emailSent,
    ]);
})->middleware('throttle:5,1');

Route::post('/send-otp', function (Request $request) {
    $request->validate([
        'email' => 'required|email',
        'purpose' => 'nullable|string'
    ]);

    $purpose = $request->purpose ?? 'registration';

    if ($purpose === 'forgot_password') {
        $user = User::where('email', $request->email)->first();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'No account found with this email address.'
            ], 404);
        }
    }

    $otp = sprintf("%06d", random_int(100000, 999999));
    $cacheKey = 'otp_' . $purpose . '_' . $request->email;

    \Illuminate\Support\Facades\Cache::put($cacheKey, $otp, now()->addMinutes(10));

    if ($purpose === 'forgot_password') {
        try {
            DB::table('password_resets')->updateOrInsert(
                ['email' => $request->email],
                ['token' => Hash::make($otp), 'created_at' => now()]
            );
        } catch (\Throwable $e) {
            try {
                DB::table('password_reset_tokens')->updateOrInsert(
                    ['email' => $request->email],
                    ['token' => Hash::make($otp), 'created_at' => now()]
                );
            } catch (\Throwable $e2) {}
        }
    }

    $emailSent = false;
    try {
        Mail::send('email.otp_verification', [
            'otp_code' => $otp,
            'email' => $request->email,
            'purpose' => $purpose,
        ], function ($message) use ($request, $otp) {
            $fromAddress = env('MAIL_FROM_ADDRESS', 'info@darzidesk.shop');
            $fromName = env('MAIL_FROM_NAME', 'DarziDesk');
            $message->from($fromAddress, $fromName)
                    ->to($request->email)
                    ->subject('Your DarziDesk Verification Code: ' . $otp);
        });
        $emailSent = true;
    } catch (\Throwable $e) {
        \Log::error('SMTP OTP Mail send failed for ' . $request->email . ': ' . $e->getMessage());
    }

    return response()->json([
        'success' => true,
        'message' => 'Verification code sent to ' . $request->email,
        'email_sent' => $emailSent,
    ]);
})->middleware('throttle:5,1');

Route::post('/verify-otp', function (Request $request) {
    $request->validate([
        'email' => 'required|email',
        'otp' => 'required|string',
        'purpose' => 'nullable|string'
    ]);

    $purpose = $request->purpose ?? 'registration';
    $cacheKey = 'otp_' . $purpose . '_' . $request->email;
    $cachedOtp = \Illuminate\Support\Facades\Cache::get($cacheKey);

    if (!$cachedOtp || (string)$cachedOtp !== (string)$request->otp) {
        return response()->json([
            'success' => false,
            'message' => 'Invalid or expired OTP code.'
        ], 422);
    }

    return response()->json([
        'success' => true,
        'message' => 'OTP verified successfully.'
    ]);
})->middleware('throttle:10,1');

Route::post('/reset-password', function (Request $request) {
    $request->validate([
        'email' => 'required|email',
        'otp' => 'required',
        'password' => 'required|min:6|confirmed',
    ]);

    $user = User::where('email', $request->email)->first();
    if (!$user) {
        return response()->json(['success' => false, 'message' => 'User not found'], 404);
    }

    $resetRecord = DB::table('password_resets')->where('email', $user->email)->first();
    if (!$resetRecord) {
        $resetRecord = DB::table('password_reset_tokens')->where('email', $user->email)->first();
    }

    $otpExpired = !$resetRecord
        || empty($resetRecord->created_at)
        || \Carbon\Carbon::parse($resetRecord->created_at)->lt(now()->subMinutes(15));

    if ($otpExpired || !Hash::check((string) $request->otp, $resetRecord->token)) {
        return response()->json(['success' => false, 'message' => 'Invalid or expired OTP code'], 400);
    }

    $user->password = Hash::make($request->password);
    $user->save();

    // Sign out every device that was using the old password.
    $user->tokens()->delete();

    try {
        DB::table('password_resets')->where('email', $user->email)->delete();
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
    } catch (\Throwable $e) {}

    return response()->json(['success' => true, 'message' => 'Password reset successfully. You can now log in.']);
})->middleware('throttle:5,1');

// Customer Self-Registration
Route::post('/register/customer', [\App\Http\Controllers\Api\CustomerPortalController::class, 'registerCustomer'])->middleware('throttle:5,1');

// Simplified Phone Number + OTP authentication (MSG91)
Route::prefix('auth/phone')->group(function () {
    Route::post('/send-otp', [\App\Http\Controllers\Api\PhoneAuthController::class, 'sendOtp'])->middleware('throttle:5,1');
    Route::post('/verify-otp', [\App\Http\Controllers\Api\PhoneAuthController::class, 'verifyOtp'])->middleware('throttle:10,1');
    Route::post('/complete-registration', [\App\Http\Controllers\Api\PhoneAuthController::class, 'completeRegistration'])->middleware('throttle:10,1');
});

// Public Order Tracking Endpoint. Matches ONLY the unguessable tracking token: sequential
// order numbers/ids are never accepted, so orders can't be enumerated across shops.
Route::get('/orders/track/{token}', function ($token) {
    $order = strlen($token) > 100 ? null : \App\Models\Order::where('tracking_token', $token)
        ->with(['customers', 'clothTypes', 'productionStage'])
        ->first();

    if (!$order) {
        return response()->json(['success' => false, 'message' => 'Order not found with provided tracking code'], 404);
    }

    return response()->json([
        'success' => true,
        'order' => [
            'id' => $order->id,
            'order_id' => $order->order_id,
            'customer_name' => $order->customers->name ?? 'Customer',
            'cloth_type' => $order->clothTypes->title ?? 'Custom Garment',
            'fabric' => $order->febric ?? 'Custom Fabric',
            'status' => $order->status,
            'stage' => $order->productionStage->name ?? 'Pending',
            'order_date' => $order->order_date,
            'deadline' => $order->deadline_date,
            'tracking_token' => $order->tracking_token,
        ],
    ]);
})->middleware('throttle:30,1');

// Public Tailor Marketplace & Catalog Discovery Routes (No Auth Required)
Route::get('/marketplace/shops', [\App\Http\Controllers\Api\TailorMarketplaceController::class, 'index']);
Route::get('/marketplace/categories', [\App\Http\Controllers\Api\TailorMarketplaceController::class, 'categories']);
Route::get('/marketplace/shops/{id}', [\App\Http\Controllers\Api\TailorMarketplaceController::class, 'show']);

// Catalog & settings endpoints (/tailor-services, /cloth-types, /measurement-units, /settings) are
// shop-scoped (parentId()) and the app only calls them after login, so they live in the auth group below.

Route::middleware(['auth:sanctum', 'customer.restrict', 'subscription.active'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // FCM Push Notification Token Storage & Testing
    Route::post('/save-fcm-token', function (Request $request) {
        $request->validate(['fcm_token' => 'required|string']);
        $user = $request->user();
        $user->fcm_token = $request->fcm_token;
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'FCM device token registered successfully',
        ]);
    });

    Route::post('/test-push-notification', function (Request $request) {
        abort_unless(config('app.debug'), 404);
        $user = $request->user();
        $token = $request->fcm_token ?? $user->fcm_token;

        if (empty($token)) {
            return response()->json([
                'success' => false,
                'message' => 'No FCM device token registered for current user.',
            ], 422);
        }

        $title = $request->title ?? '✂️ DarziDesk Boutique Update';
        $body = $request->body ?? 'Order #ORD-1088 custom suit has been assigned to Master Tailor.';

        $sent = \App\Services\FcmService::sendNotification($token, $title, $body, [
            'order_id' => '1088',
            'type' => 'order_status_update',
            'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
        ]);

        return response()->json([
            'success' => $sent,
            'message' => $sent ? 'Test FCM notification sent successfully!' : 'Failed to deliver FCM notification. Check server logs.',
        ]);
    });

    // Authenticated Customer Portal Routes
    Route::get('/customer/dashboard', [\App\Http\Controllers\Api\CustomerPortalController::class, 'dashboard']);
    Route::get('/customer/orders', [\App\Http\Controllers\Api\CustomerPortalController::class, 'myOrders']);
    Route::get('/customer/measurements', [\App\Http\Controllers\Api\CustomerPortalController::class, 'myMeasurements']);
    Route::get('/customer/invoices', [\App\Http\Controllers\Api\CustomerPortalController::class, 'myInvoices']);
    Route::get('/customer/appointments', [\App\Http\Controllers\Api\CustomerPortalController::class, 'myAppointments']);
    Route::post('/customer/appointments', [\App\Http\Controllers\Api\CustomerPortalController::class, 'bookAppointment']);
    Route::post('/customer/orders/request', [\App\Http\Controllers\Api\CustomerPortalController::class, 'requestCustomOrder']);

    // Customer Payment Methods
    Route::get('/customer/payment-methods', [\App\Http\Controllers\Api\CustomerPaymentMethodController::class, 'index']);
    Route::post('/customer/payment-methods', [\App\Http\Controllers\Api\CustomerPaymentMethodController::class, 'store']);
    Route::put('/customer/payment-methods/{id}', [\App\Http\Controllers\Api\CustomerPaymentMethodController::class, 'update']);
    Route::delete('/customer/payment-methods/{id}', [\App\Http\Controllers\Api\CustomerPaymentMethodController::class, 'destroy']);

    // Shop Owner Services & Price List Management
    Route::get('/tailor-services', [\App\Http\Controllers\Api\TailorServiceController::class, 'index']);
    Route::post('/tailor-services', [\App\Http\Controllers\Api\TailorServiceController::class, 'store'])->middleware('perm:type=manager');
    Route::put('/tailor-services/{id}', [\App\Http\Controllers\Api\TailorServiceController::class, 'update'])->middleware('perm:type=manager');
    Route::delete('/tailor-services/{id}', [\App\Http\Controllers\Api\TailorServiceController::class, 'destroy'])->middleware('perm:type=manager');

    // Ratings & Reviews
    Route::post('/shop-reviews', [\App\Http\Controllers\Api\ShopReviewController::class, 'store']);

    // Auth & Profile Routes
    Route::post('/logout', function (Request $request) {
        $user = $request->user();

        // Stop push notifications reaching this device for the next person who signs in on it.
        // If the app sends its fcm_token, only clear it when it is still the one on file
        // (another device may have registered since); with no token given, always clear.
        $deviceToken = $request->input('fcm_token');
        if (!empty($user->fcm_token) && (empty($deviceToken) || hash_equals((string) $user->fcm_token, (string) $deviceToken))) {
            $user->fcm_token = null;
            $user->save();
        }

        $token = $user->currentAccessToken();
        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        return response()->json(['success' => true, 'message' => 'Logged out successfully']);
    });
    // Account deletion (Play Store / App Store requirement); customers may call it too.
    Route::post('/account/delete', [\App\Http\Controllers\Api\AccountController::class, 'destroy'])->middleware('throttle:5,1');

    Route::get('/profile', function (Request $request) {
        $user = $request->user();
        $profileUrl = !empty($user->profile) ? asset('/storage/upload/profile/' . $user->profile) : null;
        $logoUrl = !empty($user->shop_logo) ? asset('/storage/upload/profile/' . $user->shop_logo) : null;
        return response()->json([
            'success' => true,
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone_number' => $user->phone_number,
                'bio' => $user->bio ?? '',
                'type' => $user->type,
                'shop_name' => $user->shop_name ?? '',
                'address' => $user->address ?? '',
                'city' => $user->city ?? '',
                'shop_logo' => $logoUrl,
                'profile' => $profileUrl,
                'profile_photo_url' => $profileUrl,
                'lang' => $user->lang ?? 'en',
                'parent_id' => $user->parent_id ?? 1,
                'role' => $user->apiRoleName(),
                'permissions' => $user->apiPermissionNames(),
                'is_worker' => $user->isWorker(),
            ]
        ]);
    });
    Route::post('/profile', function (Request $request) {
        $user = $request->user();
        $request->validate([
            'name' => 'nullable|string',
            'email' => 'nullable|email|unique:users,email,' . $user->id,
            // Only raster images; the server picks the extension from the file contents (hashName),
            // so a renamed script can never be saved as an executable .php file.
            'profile_image' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:10240',
            'profile' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:10240',
            'logo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:10240',
            'shop_logo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:10240',
            'bio' => 'nullable|string|max:1000',
        ]);

        if ($request->has('name')) $user->name = $request->name;
        if ($request->has('email')) $user->email = $request->email;
        if ($request->has('phone_number')) $user->phone_number = $request->phone_number;
        if ($request->has('bio')) $user->bio = $request->bio;
        if ($request->has('shop_name')) $user->shop_name = $request->shop_name;
        if ($request->has('business_name')) $user->shop_name = $request->business_name;
        if ($request->has('address')) $user->address = $request->address;
        if ($request->has('shop_address')) $user->address = $request->shop_address;
        if ($request->has('city')) $user->city = $request->city;

        if ($request->hasFile('profile_image') || $request->hasFile('profile')) {
            $file = $request->file('profile_image') ?? $request->file('profile');
            $filename = $file->hashName();
            $dir = public_path('storage/upload/profile');
            if (!file_exists($dir)) {
                mkdir($dir, 0777, true);
            }
            $file->move($dir, $filename);
            $user->profile = $filename;
        }

        if ($request->hasFile('logo') || $request->hasFile('shop_logo')) {
            $file = $request->file('logo') ?? $request->file('shop_logo');
            $filename = 'logo_' . $file->hashName();
            $dir = public_path('storage/upload/profile');
            if (!file_exists($dir)) {
                mkdir($dir, 0777, true);
            }
            $file->move($dir, $filename);
            $user->shop_logo = $filename;
        }

        $user->save();

        $profileUrl = !empty($user->profile) ? asset('/storage/upload/profile/' . $user->profile) : null;
        $logoUrl = !empty($user->shop_logo) ? asset('/storage/upload/profile/' . $user->shop_logo) : null;

        return response()->json([
            'success' => true,
            'message' => 'Profile updated successfully',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone_number' => $user->phone_number,
                'bio' => $user->bio ?? '',
                'type' => $user->type,
                'shop_name' => $user->shop_name ?? '',
                'address' => $user->address ?? '',
                'city' => $user->city ?? '',
                'shop_logo' => $logoUrl,
                'profile' => $profileUrl,
                'profile_photo_url' => $profileUrl,
                'lang' => $user->lang ?? 'en',
                'parent_id' => $user->parent_id ?? 1,
            ]
        ]);
    });
    Route::post('/business-details', function (Request $request) {
        $user = $request->user();
        $request->validate([
            'name' => 'nullable|string|max:255',
            'shop_name' => 'nullable|string|max:255',
            'business_name' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:1000',
            'shop_address' => 'nullable|string|max:1000',
            'email' => 'nullable|email|unique:users,email,' . $user->id,
            'phone_number' => 'nullable|string',
            'city' => 'nullable|string',
            'logo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:10240',
            'shop_logo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:10240',
            'bio' => 'nullable|string|max:1000',
            'gstin' => ['nullable', 'string', 'max:20', \App\Services\GstCalculator::gstinRule()], // Wave2B
        ]);

        if ($request->has('name')) $user->name = $request->name;
        if ($request->has('email')) $user->email = $request->email;
        if ($request->has('phone_number')) $user->phone_number = $request->phone_number;
        // Wave2B: shop GSTIN (the state code follows the GSTIN; POST /api/settings/gst sets it alone).
        if ($request->exists('gstin') && (int) $user->id === (int) parentId()) {
            $user->gstin = \App\Services\GstCalculator::normalizeGstin($request->gstin);
            if (!empty($user->gstin)) $user->state_code = \App\Services\GstCalculator::stateFromGstin($user->gstin);
        }
        if ($request->has('whatsapp_number')) $user->whatsapp_number = $request->whatsapp_number;
        if ($request->has('website')) $user->website = $request->website;
        if ($request->has('business_hours')) {
            $user->business_hours = is_string($request->business_hours)
                ? $request->business_hours
                : json_encode($request->business_hours);
        }

        $shopName = $request->shop_name ?? $request->business_name ?? $user->shop_name;
        $address = $request->address ?? $request->shop_address ?? $user->address;

        if ($shopName) $user->shop_name = $shopName;
        if ($address) $user->address = $address;
        if ($request->has('city')) $user->city = $request->city;

        if ($request->hasFile('logo') || $request->hasFile('shop_logo')) {
            $file = $request->file('logo') ?? $request->file('shop_logo');
            if ($file && $file->isValid()) {
                $filename = 'logo_' . $file->hashName();
                $dir = public_path('storage/upload/profile');
                if (!file_exists($dir)) {
                    mkdir($dir, 0777, true);
                }
                $file->move($dir, $filename);
                $user->shop_logo = $filename;
            }
        }

        $user->save();

        $profileUrl = !empty($user->profile) ? asset('/storage/upload/profile/' . $user->profile) : null;
        $logoUrl = !empty($user->shop_logo) ? asset('/storage/upload/profile/' . $user->shop_logo) : null;

        return response()->json([
            'success' => true,
            'message' => 'Business details updated successfully',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone_number' => $user->phone_number,
                'whatsapp_number' => $user->whatsapp_number ?? $user->phone_number,
                'type' => $user->type,
                'shop_name' => $user->shop_name ?? '',
                'address' => $user->address ?? '',
                'city' => $user->city ?? '',
                'website' => $user->website ?? '',
                'business_hours' => $user->business_hours,
                'gstin' => $user->gstin, // Wave2B
                'state_code' => $user->state_code, // Wave2B
                'shop_logo' => $logoUrl,
                'profile' => $profileUrl,
                'profile_photo_url' => $profileUrl,
                'lang' => $user->lang ?? 'en',
                'parent_id' => $user->parent_id ?? 1,
            ]
        ]);
    });
    Route::post('/change-password', function (Request $request) {
        $request->validate(['current_password' => 'required', 'new_password' => 'required|min:6|confirmed']);
        $user = $request->user();
        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json(['success' => false, 'message' => 'Current password is incorrect'], 422);
        }
        $user->password = Hash::make($request->new_password);
        $user->save();
        // Keep the current device signed in, sign out every other device.
        $currentTokenId = optional($user->currentAccessToken())->id;
        $user->tokens()->when($currentTokenId, fn ($q) => $q->where('id', '!=', $currentTokenId))->delete();
        return response()->json(['success' => true, 'message' => 'Password changed successfully']);
    });

    // Measurement Routes
    Route::get('/measurements', [\App\Http\Controllers\Api\MeasurementController::class, 'index'])->middleware('perm:manage measurement');
    Route::get('/measurements/form-data', [\App\Http\Controllers\Api\MeasurementController::class, 'getFormData'])->middleware('perm:manage measurement,create measurement,edit measurement');
    Route::post('/measurements', [\App\Http\Controllers\Api\MeasurementController::class, 'store'])->middleware('perm:create measurement');
    Route::put('/measurements/{id}', [\App\Http\Controllers\Api\MeasurementController::class, 'update'])->middleware('perm:edit measurement');
    Route::delete('/measurements/{id}', [\App\Http\Controllers\Api\MeasurementController::class, 'destroy'])->middleware('perm:delete measurement');

    // Staff Routes
    Route::get('/staff', [\App\Http\Controllers\Api\StaffController::class, 'index'])->middleware('perm:manage user');
    Route::get('/staff/roles', [\App\Http\Controllers\Api\StaffController::class, 'getRoles'])->middleware('perm:manage user,create user,edit user');
    Route::post('/staff', [\App\Http\Controllers\Api\StaffController::class, 'store'])->middleware(['perm:create user', 'plan.limit:staff']);
    Route::delete('/staff/{id}', [\App\Http\Controllers\Api\StaffController::class, 'destroy'])->middleware('perm:delete user');

    // Order Routes
    Route::get('/orders', [\App\Http\Controllers\Api\OrderController::class, 'index'])->middleware('perm:manage order');
    Route::get('/orders/statuses', [\App\Http\Controllers\Api\OrderController::class, 'getStatuses'])->middleware('perm:manage order,show order');
    Route::post('/orders', [\App\Http\Controllers\Api\OrderController::class, 'store'])->middleware('perm:create order');
    Route::get('/orders/{id}', [\App\Http\Controllers\Api\OrderController::class, 'show'])->middleware('perm:manage order,show order');
    Route::put('/orders/{id}', [\App\Http\Controllers\Api\OrderController::class, 'update'])->middleware('perm:edit order');
    Route::delete('/orders/{id}', [\App\Http\Controllers\Api\OrderController::class, 'destroy'])->middleware('perm:delete order');
    Route::patch('/orders/{id}/status', [\App\Http\Controllers\Api\OrderController::class, 'updateStatus'])->middleware('perm:edit order,update order status');
    Route::get('/orders/{id}/tag-pdf', [\App\Http\Controllers\Api\OrderController::class, 'downloadGarmentTagPdf'])->middleware('perm:manage order,show order');

    // Expense Routes
    Route::get('/expenses', [\App\Http\Controllers\Api\ExpenseController::class, 'index'])->middleware('perm:manage expense');
    Route::get('/expenses/categories', [\App\Http\Controllers\Api\ExpenseController::class, 'getCategories'])->middleware('perm:manage expense,create expense,edit expense');
    Route::post('/expenses', [\App\Http\Controllers\Api\ExpenseController::class, 'store'])->middleware('perm:create expense');
    Route::put('/expenses/{id}', [\App\Http\Controllers\Api\ExpenseController::class, 'update'])->middleware('perm:edit expense');
    Route::delete('/expenses/{id}', [\App\Http\Controllers\Api\ExpenseController::class, 'destroy'])->middleware('perm:delete expense');

    // Invoice Routes
    Route::get('/invoices', [\App\Http\Controllers\Api\InvoiceController::class, 'index'])->middleware('perm:manage invoice');
    Route::post('/invoices', [\App\Http\Controllers\Api\InvoiceController::class, 'store'])->middleware('perm:create invoice');
    Route::get('/invoices/{id}', [\App\Http\Controllers\Api\InvoiceController::class, 'show'])->middleware('perm:manage invoice,show invoice');
    Route::put('/invoices/{id}', [\App\Http\Controllers\Api\InvoiceController::class, 'update'])->middleware('perm:edit invoice');
    Route::delete('/invoices/{id}', [\App\Http\Controllers\Api\InvoiceController::class, 'destroy'])->middleware('perm:delete invoice');
    Route::get('/invoices/{id}/receipt', [\App\Http\Controllers\Api\InvoiceController::class, 'receipt'])->name('api.receipt')->middleware('perm:manage invoice,show invoice');
    
    // Invoice Items & Payments
    Route::post('/invoices/{id}/items', [\App\Http\Controllers\Api\InvoiceController::class, 'invoiceItemStore'])->middleware('perm:create invoice item');
    Route::delete('/invoices/{invoice_id}/items/{id}', [\App\Http\Controllers\Api\InvoiceController::class, 'invoiceItemDestroy'])->middleware('perm:delete invoice item');
    Route::post('/invoices/{id}/payments', [\App\Http\Controllers\Api\InvoiceController::class, 'invoicePaymentStore'])->middleware('perm:create invoice payment');
    Route::delete('/invoices/{invoice_id}/payments/{id}', [\App\Http\Controllers\Api\InvoiceController::class, 'invoicePaymentDestroy'])->middleware('perm:delete invoice payment');

    // Customer Routes
    Route::get('/customers', [\App\Http\Controllers\Api\CustomerController::class, 'index'])->middleware('perm:manage customer');
    Route::get('/customers/{id}', [\App\Http\Controllers\Api\CustomerController::class, 'show'])->middleware('perm:manage customer,show customer');
    Route::post('/customers', [\App\Http\Controllers\Api\CustomerController::class, 'store'])->middleware(['perm:create customer', 'plan.limit:customer']);
    Route::put('/customers/{id}', [\App\Http\Controllers\Api\CustomerController::class, 'update'])->middleware('perm:edit customer');
    Route::delete('/customers/{id}', [\App\Http\Controllers\Api\CustomerController::class, 'destroy'])->middleware('perm:delete customer');

    // Cloth Type Routes
    Route::get('/cloth-types', [\App\Http\Controllers\Api\ClothTypeController::class, 'index']);
    Route::post('/cloth-types', [\App\Http\Controllers\Api\ClothTypeController::class, 'store'])->middleware(['perm:create cloth type', 'plan.limit:cloth_type']);
    Route::get('/cloth-types/{id}', [\App\Http\Controllers\Api\ClothTypeController::class, 'show'])->whereNumber('id');
    Route::put('/cloth-types/{id}', [\App\Http\Controllers\Api\ClothTypeController::class, 'update'])->middleware('perm:edit cloth type');
    Route::delete('/cloth-types/{id}', [\App\Http\Controllers\Api\ClothTypeController::class, 'destroy'])->middleware('perm:delete cloth type');
    
    // Notice Board Routes
    Route::get('/notes', [\App\Http\Controllers\Api\NoticeBoardController::class, 'index'])->middleware('perm:manage note');
    Route::post('/notes', [\App\Http\Controllers\Api\NoticeBoardController::class, 'store'])->middleware('perm:create note');
    Route::put('/notes/{id}', [\App\Http\Controllers\Api\NoticeBoardController::class, 'update'])->middleware('perm:edit note');
    Route::delete('/notes/{id}', [\App\Http\Controllers\Api\NoticeBoardController::class, 'destroy'])->middleware('perm:delete note');
    
    // Report Routes
    // Reports
    Route::get('/reports/yearly-profit-loss', [\App\Http\Controllers\Api\ReportController::class, 'getYearlyProfitLoss'])->middleware('perm:manage profit loss report');
    Route::get('/reports/orders', [\App\Http\Controllers\Api\ReportController::class, 'getOrderReport'])->middleware('perm:manage order report');
    Route::get('/reports/income', [\App\Http\Controllers\Api\ReportController::class, 'getIncomeReport'])->middleware('perm:manage income report');
    Route::get('/reports/expense', [\App\Http\Controllers\Api\ReportController::class, 'getExpenseReport'])->middleware('perm:manage expense report');
    Route::get('/reports/export-pdf', [\App\Http\Controllers\Api\ReportController::class, 'exportPdf'])->middleware('perm:manage order report,manage income report,manage expense report,manage profit loss report');
    Route::get('/reports/export-csv', [\App\Http\Controllers\Api\ReportController::class, 'exportCsv'])->middleware('perm:manage order report,manage income report,manage expense report,manage profit loss report');

    // Subscription Routes
    Route::get('/subscriptions', [\App\Http\Controllers\Api\SubscriptionController::class, 'index']);
    Route::get('/subscriptions/razorpay-config', [\App\Http\Controllers\Api\SubscriptionController::class, 'getRazorpayConfig']);
    Route::post('/subscriptions/create-razorpay-order', [\App\Http\Controllers\Api\SubscriptionController::class, 'createRazorpayOrder']);
    Route::post('/subscriptions/verify-razorpay', [\App\Http\Controllers\Api\SubscriptionController::class, 'verifyRazorpayPayment']);
    Route::get('/subscriptions/paypal-config', [\App\Http\Controllers\Api\SubscriptionController::class, 'getPaypalConfig']);
    Route::post('/subscriptions/verify-paypal', [\App\Http\Controllers\Api\SubscriptionController::class, 'verifyPaypalPayment']);
    Route::get('/subscription-transactions', [\App\Http\Controllers\Api\SubscriptionController::class, 'transactions']);

    // User Management Routes
    Route::get('/user-management/roles', [\App\Http\Controllers\Api\UserManagementController::class, 'getRoles']);
    Route::post('/user-management/roles', [\App\Http\Controllers\Api\UserManagementController::class, 'storeRole']);
    Route::put('/user-management/roles/{id}', [\App\Http\Controllers\Api\UserManagementController::class, 'updateRole']);
    Route::delete('/user-management/roles/{id}', [\App\Http\Controllers\Api\UserManagementController::class, 'destroyRole']);
    Route::post('/user-management/roles/{id}/delete', [\App\Http\Controllers\Api\UserManagementController::class, 'destroyRole']);
    Route::get('/user-management/logged-history', [\App\Http\Controllers\Api\UserManagementController::class, 'getLoggedHistory']);
    Route::delete('/user-management/logged-history/{id}', [\App\Http\Controllers\Api\UserManagementController::class, 'destroyLoggedHistory']);

    Route::get('/user', function (Request $request) {
        $user = $request->user();
        // Same shape as before (the serialized user) plus the role/permissions used for custom-role menus.
        return response()->json(array_merge($user->toArray(), $user->apiAccessPayload()));
    });

    // Production & Kanban Routes
    Route::get('/production/kanban', [\App\Http\Controllers\Api\ProductionController::class, 'kanban'])->middleware('perm:manage order');
    Route::post('/production/stage-update', [\App\Http\Controllers\Api\ProductionController::class, 'updateStage'])->middleware('perm:edit order');
    Route::get('/production/assignments', [\App\Http\Controllers\Api\ProductionController::class, 'assignments']);
    Route::post('/production/assign', [\App\Http\Controllers\Api\ProductionController::class, 'assign'])->middleware('perm:edit order');
    Route::post('/production/assignments/{id}/status', [\App\Http\Controllers\Api\ProductionController::class, 'updateAssignmentStatus']);

    // Materials / Inventory Routes
    Route::get('/materials', [\App\Http\Controllers\Api\MaterialController::class, 'index'])->middleware('perm:manage order,manage invoice,type=manager');
    Route::post('/materials', [\App\Http\Controllers\Api\MaterialController::class, 'store'])->middleware('perm:type=manager');
    Route::get('/materials/{id}', [\App\Http\Controllers\Api\MaterialController::class, 'show'])->middleware('perm:manage order,manage invoice,type=manager');
    Route::put('/materials/{id}', [\App\Http\Controllers\Api\MaterialController::class, 'update'])->middleware('perm:type=manager');
    Route::delete('/materials/{id}', [\App\Http\Controllers\Api\MaterialController::class, 'destroy'])->middleware('perm:type=manager');
    Route::post('/materials/{id}/restock', [\App\Http\Controllers\Api\MaterialController::class, 'restock'])->middleware('perm:type=manager');

    // Supplier Directory Routes
    Route::get('/suppliers', [\App\Http\Controllers\Api\SupplierController::class, 'index'])->middleware('perm:type=manager');
    Route::post('/suppliers', [\App\Http\Controllers\Api\SupplierController::class, 'store'])->middleware('perm:type=manager');
    Route::get('/suppliers/{id}', [\App\Http\Controllers\Api\SupplierController::class, 'show'])->middleware('perm:type=manager');
    Route::put('/suppliers/{id}', [\App\Http\Controllers\Api\SupplierController::class, 'update'])->middleware('perm:type=manager');
    Route::delete('/suppliers/{id}', [\App\Http\Controllers\Api\SupplierController::class, 'destroy'])->middleware('perm:type=manager');

    // POS Routes
    Route::get('/pos/catalog', [\App\Http\Controllers\Api\PosController::class, 'catalog'])->middleware('perm:manage invoice,create invoice');
    Route::get('/pos/queue', [\App\Http\Controllers\Api\PosController::class, 'queue'])->middleware('perm:manage invoice,create invoice');
    Route::get('/pos/history', [\App\Http\Controllers\Api\PosController::class, 'history'])->middleware('perm:manage invoice');
    Route::post('/pos/store', [\App\Http\Controllers\Api\PosController::class, 'store'])->middleware('perm:create invoice');

    // Financial Analytics Route
    Route::get('/financials/analytics', [\App\Http\Controllers\Api\FinancialAnalyticsController::class, 'index'])->middleware('perm:manage profit loss report,manage income report');

    // Measurement History Route
    Route::get('/customers/{id}/measurement-history', function ($id) {
        $histories = \App\Models\MeasurementHistory::where('customer_id', $id)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($h) {
                return [
                    'id' => $h->id,
                    'field_name' => $h->field_name,
                    'old_value' => $h->old_value,
                    'new_value' => $h->new_value,
                    'changed_at' => $h->created_at->format('Y-m-d H:i'),
                ];
            });
        return response()->json(['success' => true, 'history' => $histories]);
    })->middleware('perm:manage customer,show customer,manage measurement');

    // Settings Routes
    Route::get('/settings', [\App\Http\Controllers\Api\SettingController::class, 'index']);
    Route::post('/settings', [\App\Http\Controllers\Api\SettingController::class, 'store']);

    // Production Stage Configuration Routes
    Route::get('/production-stages', [\App\Http\Controllers\Api\ProductionStageController::class, 'index']);
    Route::post('/production-stages', [\App\Http\Controllers\Api\ProductionStageController::class, 'store'])->middleware('perm:type=manager');
    Route::put('/production-stages/{id}', [\App\Http\Controllers\Api\ProductionStageController::class, 'update'])->middleware('perm:type=manager');
    Route::delete('/production-stages/{id}', [\App\Http\Controllers\Api\ProductionStageController::class, 'destroy'])->middleware('perm:type=manager');

    // Notification Center Routes
    Route::get('/notifications', [\App\Http\Controllers\Api\NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [\App\Http\Controllers\Api\NotificationController::class, 'markAllAsRead']);
    Route::post('/notifications/{id}/read', [\App\Http\Controllers\Api\NotificationController::class, 'markAsRead']);
    Route::delete('/notifications/clear-all', [\App\Http\Controllers\Api\NotificationController::class, 'clearAll']);
    Route::post('/notifications/clear-all', [\App\Http\Controllers\Api\NotificationController::class, 'clearAll']);
    Route::delete('/notifications/{id}', [\App\Http\Controllers\Api\NotificationController::class, 'destroy']);


    // Expense Categories Routes
    Route::get('/expense-categories', [\App\Http\Controllers\Api\ExpenseCategoryController::class, 'index'])->middleware('perm:manage expense,manage expense category');
    Route::post('/expense-categories', [\App\Http\Controllers\Api\ExpenseCategoryController::class, 'store'])->middleware('perm:create expense category,craete expense category');
    Route::put('/expense-categories/{id}', [\App\Http\Controllers\Api\ExpenseCategoryController::class, 'update'])->middleware('perm:edit expense category');
    Route::delete('/expense-categories/{id}', [\App\Http\Controllers\Api\ExpenseCategoryController::class, 'destroy'])->middleware('perm:delete expense category');

    // Measurement Units Routes
    Route::get('/measurement-units', [\App\Http\Controllers\Api\MeasurementUnitController::class, 'index']);
    Route::post('/measurement-units', [\App\Http\Controllers\Api\MeasurementUnitController::class, 'store'])->middleware('perm:create measurement unit');
    Route::put('/measurement-units/{id}', [\App\Http\Controllers\Api\MeasurementUnitController::class, 'update'])->middleware('perm:edit measurement unit');
    Route::delete('/measurement-units/{id}', [\App\Http\Controllers\Api\MeasurementUnitController::class, 'destroy'])->middleware('perm:delete measurement unit');

    // Tax Rates Routes
    Route::get('/taxes', [\App\Http\Controllers\Api\TaxController::class, 'index']);
    Route::post('/taxes', [\App\Http\Controllers\Api\TaxController::class, 'store'])->middleware('perm:create tax');
    Route::put('/taxes/{id}', [\App\Http\Controllers\Api\TaxController::class, 'update'])->middleware('perm:edit tax');
    Route::delete('/taxes/{id}', [\App\Http\Controllers\Api\TaxController::class, 'destroy'])->middleware('perm:delete tax');

    // Support Tickets / Helpdesk Routes
    Route::get('/support-tickets', [\App\Http\Controllers\Api\SupportController::class, 'index']);
    Route::post('/support-tickets', [\App\Http\Controllers\Api\SupportController::class, 'store']);
    Route::get('/support-tickets/{id}', [\App\Http\Controllers\Api\SupportController::class, 'show']);
    Route::post('/support-tickets/{id}/reply', [\App\Http\Controllers\Api\SupportController::class, 'reply']);

    // QR Code & Garment Tag Scanning Routes
    Route::get('/qr/{code}', [\App\Http\Controllers\Api\QrCodeController::class, 'generateSvg']);
    Route::post('/orders/scan', [\App\Http\Controllers\Api\QrCodeController::class, 'scan'])->middleware('perm:manage order');

    // WhatsApp & Twilio SMS Automation Routes
    Route::get('/whatsapp/settings', [\App\Http\Controllers\Api\WhatsAppWebhookController::class, 'getSettings']);
    Route::post('/whatsapp/settings', [\App\Http\Controllers\Api\WhatsAppWebhookController::class, 'updateSettings']);
    Route::post('/whatsapp/send-notification', [\App\Http\Controllers\Api\WhatsAppWebhookController::class, 'sendCustomNotification']);

    // Tailor Ledger & Payout Settlement Routes
    Route::get('/tailor-ledger', [\App\Http\Controllers\Api\TailorLedgerController::class, 'index'])->middleware('perm:manage user');
    Route::post('/tailor-ledger/advance', [\App\Http\Controllers\Api\TailorLedgerController::class, 'recordAdvance'])->middleware('perm:manage user');
    Route::post('/tailor-ledger/settle', [\App\Http\Controllers\Api\TailorLedgerController::class, 'processSettlement'])->middleware('perm:manage user');

    // --- Wave2B: UPI & GST ---
    Route::get('/invoices/{id}/upi', [\App\Http\Controllers\Api\InvoiceCollectionController::class, 'upi'])->whereNumber('id')->middleware('perm:manage invoice,show invoice');
    Route::post('/invoices/{id}/payment-link', [\App\Http\Controllers\Api\InvoiceCollectionController::class, 'createPaymentLink'])->whereNumber('id')->middleware(['perm:manage invoice,show invoice', 'throttle:20,1']);
    Route::get('/invoices/{id}/payment-links', [\App\Http\Controllers\Api\InvoiceCollectionController::class, 'paymentLinks'])->whereNumber('id')->middleware('perm:manage invoice,show invoice');
    Route::get('/settings/payments', [\App\Http\Controllers\Api\InvoiceCollectionController::class, 'paymentSettings'])->middleware('perm:type=manager');
    Route::post('/settings/payments', [\App\Http\Controllers\Api\InvoiceCollectionController::class, 'updatePaymentSettings'])->middleware('perm:type=manager');
    Route::get('/settings/gst', [\App\Http\Controllers\Api\InvoiceCollectionController::class, 'gstSettings'])->middleware('perm:type=manager');
    Route::post('/settings/gst', [\App\Http\Controllers\Api\InvoiceCollectionController::class, 'updateGstSettings'])->middleware('perm:type=manager');
    Route::get('/reports/gstr1', [\App\Http\Controllers\Api\InvoiceCollectionController::class, 'gstr1'])->middleware('perm:manage income report');
    // --- end Wave2B ---

    // --- Wave2C: photos & worker mode ---
    // Photo permissions are checked in the controller (assigned workers may add finished/fitting order photos).
    Route::get('/orders/{id}/photos', [\App\Http\Controllers\Api\MediaController::class, 'orderIndex'])->whereNumber('id');
    Route::post('/orders/{id}/photos', [\App\Http\Controllers\Api\MediaController::class, 'orderStore'])->whereNumber('id')->middleware('throttle:60,1');
    Route::get('/measurements/{id}/photos', [\App\Http\Controllers\Api\MediaController::class, 'measurementIndex'])->whereNumber('id');
    Route::post('/measurements/{id}/photos', [\App\Http\Controllers\Api\MediaController::class, 'measurementStore'])->whereNumber('id')->middleware('throttle:60,1');
    Route::get('/customers/{id}/photos', [\App\Http\Controllers\Api\MediaController::class, 'customerIndex'])->whereNumber('id');
    Route::post('/customers/{id}/photos', [\App\Http\Controllers\Api\MediaController::class, 'customerStore'])->whereNumber('id')->middleware('throttle:60,1');
    Route::delete('/photos/{id}', [\App\Http\Controllers\Api\MediaController::class, 'destroy'])->whereNumber('id');

    // Worker (tailor) mode: own tasks / completion / earnings.
    Route::get('/worker/tasks', [\App\Http\Controllers\Api\WorkerController::class, 'tasks']);
    Route::post('/worker/tasks/{id}/complete', [\App\Http\Controllers\Api\WorkerController::class, 'complete'])->whereNumber('id');
    Route::get('/worker/earnings', [\App\Http\Controllers\Api\WorkerController::class, 'earnings']);

    // Piece-rate card.
    Route::get('/piece-rates', [\App\Http\Controllers\Api\PieceRateController::class, 'index'])->middleware('perm:manage user,type=manager');
    Route::post('/piece-rates', [\App\Http\Controllers\Api\PieceRateController::class, 'store'])->middleware('perm:manage user,type=manager');
    Route::put('/piece-rates/{id}', [\App\Http\Controllers\Api\PieceRateController::class, 'update'])->whereNumber('id')->middleware('perm:manage user,type=manager');
    Route::delete('/piece-rates/{id}', [\App\Http\Controllers\Api\PieceRateController::class, 'destroy'])->whereNumber('id')->middleware('perm:manage user,type=manager');
    // --- end Wave2C ---

    // --- Wave2A: documents & reminders ---
    // PDFs open inline (add ?download=1 to force a download). share-links also returns signed public PDF URLs.
    Route::get('/invoices/{id}/pdf', [\App\Http\Controllers\Api\DocumentController::class, 'invoicePdf'])->whereNumber('id')->middleware('perm:manage invoice,show invoice');
    Route::get('/invoices/{id}/payments/{paymentId}/receipt-pdf', [\App\Http\Controllers\Api\DocumentController::class, 'receiptPdf'])->whereNumber('id')->whereNumber('paymentId')->middleware('perm:manage invoice,show invoice');
    Route::get('/orders/{id}/ready-slip-pdf', [\App\Http\Controllers\Api\DocumentController::class, 'readySlipPdf'])->whereNumber('id')->middleware('perm:manage order,show order');
    Route::get('/orders/{id}/share-links', [\App\Http\Controllers\Api\DocumentController::class, 'shareLinks'])->whereNumber('id')->middleware('perm:manage order,show order');
    Route::get('/settings/reminders', [\App\Http\Controllers\Api\ReminderSettingController::class, 'show'])->middleware('perm:type=manager');
    Route::post('/settings/reminders', [\App\Http\Controllers\Api\ReminderSettingController::class, 'update'])->middleware('perm:type=manager');
    // --- end Wave2A ---

    // Fitting & Trial Appointment Routes
    Route::get('/appointments', [\App\Http\Controllers\Api\AppointmentController::class, 'index'])->middleware('perm:manage customer');
    Route::post('/appointments', [\App\Http\Controllers\Api\AppointmentController::class, 'store'])->middleware('perm:manage customer');
    Route::put('/appointments/{id}/status', [\App\Http\Controllers\Api\AppointmentController::class, 'updateStatus'])->middleware('perm:manage customer');

    // Multi-Store Branch Routes
    Route::get('/branches', [\App\Http\Controllers\Api\BranchController::class, 'index']);
    Route::post('/branches', [\App\Http\Controllers\Api\BranchController::class, 'store'])->middleware('perm:type=manager');
    Route::put('/branches/{id}', [\App\Http\Controllers\Api\BranchController::class, 'update'])->whereNumber('id')->middleware('perm:type=manager');
    // "switch" must be registered before the POST /branches/{id} update alias (and {id} is numeric-only).
    Route::post('/branches/switch', [\App\Http\Controllers\Api\BranchController::class, 'switchBranch']);
    Route::post('/branches/{id}', [\App\Http\Controllers\Api\BranchController::class, 'update'])->whereNumber('id')->middleware('perm:type=manager');
    Route::post('/branches/{id}/toggle-status', [\App\Http\Controllers\Api\BranchController::class, 'toggleStatus'])->middleware('perm:type=manager');
    Route::delete('/branches/{id}', [\App\Http\Controllers\Api\BranchController::class, 'destroy'])->middleware('perm:type=manager');
    Route::post('/branches/{id}/delete', [\App\Http\Controllers\Api\BranchController::class, 'destroy'])->middleware('perm:type=manager');

    // WebSocket / Pusher Broadcast Config & Channel Authentication
    Route::get('/broadcasting/config', function () {
        return response()->json([
            'success' => true,
            'broadcaster' => config('broadcasting.default'),
            'key' => env('PUSHER_APP_KEY', 'darzidesk-key'),
            'cluster' => env('PUSHER_APP_CLUSTER', 'mt1'),
            'host' => env('PUSHER_HOST', 'api-mt1.pusher.com'),
            'port' => (int) env('PUSHER_PORT', 443),
            'scheme' => env('PUSHER_SCHEME', 'https'),
        ]);
    });

    Route::post('/broadcasting/auth', function (\Illuminate\Http\Request $request) {
        return \Illuminate\Support\Facades\Broadcast::auth($request);
    });
});

// Public WhatsApp Webhook Route
Route::get('/webhooks/whatsapp', [\App\Http\Controllers\Api\WhatsAppWebhookController::class, 'verifyWebhook'])->middleware('throttle:30,1');
Route::post('/webhooks/whatsapp', [\App\Http\Controllers\Api\WhatsAppWebhookController::class, 'handleWebhook'])->middleware('throttle:120,1');

// --- Wave2B: UPI & GST (public) ---
// Razorpay webhook of a shop's own Razorpay account; authenticated by X-Razorpay-Signature.
Route::post('/webhooks/razorpay/{shop}', [\App\Http\Controllers\Api\RazorpayWebhookController::class, 'handle'])->whereNumber('shop')->middleware('throttle:120,1');
// --- end Wave2B ---

// --- Wave2A: documents & reminders (public, signed) ---
// Temporary signed links (7 days) from GET /api/orders/{id}/share-links and WhatsApp auto-send,
// so a customer can open the PDF without logging in. Tampered or expired links get 403.
Route::middleware(['signed', 'throttle:30,1'])->prefix('public/documents')->group(function () {
    Route::get('/invoice/{id}', [\App\Http\Controllers\Api\DocumentController::class, 'publicInvoicePdf'])->whereNumber('id')->name('documents.public.invoice');
    Route::get('/invoice/{id}/payments/{paymentId}', [\App\Http\Controllers\Api\DocumentController::class, 'publicReceiptPdf'])->whereNumber('id')->whereNumber('paymentId')->name('documents.public.receipt');
    Route::get('/order/{id}/ready-slip', [\App\Http\Controllers\Api\DocumentController::class, 'publicReadySlipPdf'])->whereNumber('id')->name('documents.public.ready-slip');
});
// --- end Wave2A ---
