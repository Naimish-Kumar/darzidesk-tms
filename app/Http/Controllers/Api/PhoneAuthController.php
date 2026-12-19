<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Msg91Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class PhoneAuthController extends Controller
{
    public function sendOtp(Request $request, Msg91Service $msg91)
    {
        $request->validate([
            'phone_number' => 'required|string|min:8|max:20',
        ]);

        $result = $msg91->sendOtp($request->phone_number);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    public function verifyOtp(Request $request, Msg91Service $msg91)
    {
        // Fast path: client-side MSG91 SendOTP SDK already verified the SMS OTP and sends a JWT access_token.
        if ($request->filled('access_token')) {
            $request->validate([
                'access_token' => 'required|string',
                'phone_number' => 'nullable|string|min:8|max:20',
                'device_name' => 'nullable|string|max:100',
            ]);

            $tokenResult = $msg91->verifyAccessToken($request->access_token);
            if (!$tokenResult['success']) {
                return response()->json($tokenResult, 422);
            }

            $verifiedIdentifier = $tokenResult['identifier'] ?: $request->phone_number;
            if (empty($verifiedIdentifier)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Could not determine verified phone number.',
                ], 422);
            }

            $formattedPhone = $msg91->formatPhoneNumber((string) $verifiedIdentifier);
            return $this->respondWithVerifiedPhone($formattedPhone, $request, $msg91);
        }

        $request->validate([
            'phone_number' => 'required|string|min:8|max:20',
            'otp' => 'required|string|min:4|max:8',
            'req_id' => 'nullable|string',
            'device_name' => 'nullable|string|max:100',
        ]);

        $result = $msg91->verifyOtp($request->phone_number, $request->otp, $request->req_id);
        if (!$result['success']) {
            return response()->json($result, 422);
        }

        $formattedPhone = $msg91->formatPhoneNumber($request->phone_number);
        return $this->respondWithVerifiedPhone($formattedPhone, $request, $msg91);
    }

    protected function respondWithVerifiedPhone(string $formattedPhone, Request $request, Msg91Service $msg91)
    {
        $user = $this->findUserByPhone($formattedPhone, $msg91);

        if ($user) {
            if (isset($user->is_active) && $user->is_active == 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Your account is temporarily inactive. Please contact administrator.',
                ], 403);
            }

            $token = $user->createToken($request->device_name ?? 'mobile_otp')->plainTextToken;

            return response()->json([
                'success' => true,
                'is_new_user' => false,
                'token' => $token,
                'message' => 'Login successful',
                'user' => $this->formatUser($user),
            ]);
        }

        $registrationToken = Str::random(48);
        Cache::put(
            $this->registrationCacheKey($registrationToken),
            $formattedPhone,
            now()->addMinutes(15)
        );

        return response()->json([
            'success' => true,
            'is_new_user' => true,
            'registration_token' => $registrationToken,
            'phone_number' => $formattedPhone,
            'message' => 'Phone verified. Please complete your profile to finish registration.',
        ]);
    }

    public function completeRegistration(Request $request, Msg91Service $msg91)
    {
        $request->validate([
            'registration_token' => 'required|string',
            'name' => 'required|string|min:2|max:120',
            'account_type' => 'nullable|in:owner,customer',
            'shop_name' => 'nullable|string|max:150',
            'email' => 'nullable|email|max:191|unique:users,email',
            'city' => 'nullable|string|max:100',
            'device_name' => 'nullable|string|max:100',
        ]);

        $cacheKey = $this->registrationCacheKey($request->registration_token);
        $verifiedPhone = Cache::get($cacheKey);

        if (!$verifiedPhone) {
            return response()->json([
                'success' => false,
                'message' => 'Verification session expired. Please verify your phone number again.',
            ], 422);
        }

        // Prevent duplicate registration if the phone already got an account.
        $existing = $this->findUserByPhone($verifiedPhone, $msg91);
        if ($existing) {
            Cache::forget($cacheKey);
            $token = $existing->createToken($request->device_name ?? 'mobile_otp')->plainTextToken;

            return response()->json([
                'success' => true,
                'is_new_user' => false,
                'token' => $token,
                'message' => 'Account already exists. Logged in successfully.',
                'user' => $this->formatUser($existing),
            ]);
        }

        $accountType = $request->account_type ?? 'owner';
        $email = $request->filled('email')
            ? strtolower(trim($request->email))
            : 'phone_' . $verifiedPhone . '@phone.darzidesk.local';

        $user = new User();
        $user->name = trim($request->name);
        $user->email = $email;
        $user->phone_number = '+' . $verifiedPhone;
        $user->password = Hash::make(Str::random(32));
        $user->type = $accountType;
        $user->is_active = 1;
        $user->lang = 'en';
        $user->parent_id = 1;
        $user->email_verified_at = now();
        if ($request->filled('shop_name')) {
            $user->shop_name = trim($request->shop_name);
        }
        if ($request->filled('city')) {
            $user->city = trim($request->city);
        }
        $user->save();

        $role = Role::where('name', $accountType)->where('guard_name', 'web')->first();
        if ($role) {
            $user->assignRole($role);
        }

        Cache::forget($cacheKey);

        $token = $user->createToken($request->device_name ?? 'mobile_otp')->plainTextToken;

        return response()->json([
            'success' => true,
            'is_new_user' => false,
            'token' => $token,
            'message' => 'Registration completed successfully.',
            'user' => $this->formatUser($user),
        ], 201);
    }

    protected function registrationCacheKey(string $token): string
    {
        return 'phone_reg_token_' . hash('sha256', $token);
    }

    protected function findUserByPhone(string $formattedPhone, Msg91Service $msg91): ?User
    {
        $lookup = $msg91->phoneLookupKey($formattedPhone);
        if (strlen($lookup) < 8) {
            return null;
        }

        $candidates = User::whereNotNull('phone_number')
            ->where('phone_number', 'like', '%' . substr($lookup, -8))
            ->get();

        foreach ($candidates as $candidate) {
            if ($msg91->phoneLookupKey((string) $candidate->phone_number) === $lookup) {
                return $candidate;
            }
        }

        return null;
    }

    protected function formatUser(User $user): array
    {
        $profileUrl = !empty($user->profile) ? asset('/storage/upload/profile/' . $user->profile) : null;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone_number' => $user->phone_number,
            'type' => $user->type,
            'shop_name' => $user->shop_name,
            'profile' => $profileUrl,
            'profile_photo_url' => $profileUrl,
            'lang' => $user->lang ?? 'en',
            'parent_id' => $user->parent_id ?? 1,
            'created_at' => $user->created_at,
            'role' => $user->apiRoleName(),
            'permissions' => $user->apiPermissionNames(),
            'is_worker' => $user->isWorker(),
        ];
    }
}
