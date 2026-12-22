<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AccountController extends Controller
{
    /**
     * Delete (anonymise) the signed-in account.
     * Body: `confirmation` = "DELETE" (case-insensitive) OR legacy `password`.
     * The row is kept so the shop's orders and invoices stay consistent, but every personal
     * detail is removed, all tokens are revoked and the account can no longer sign in.
     * A shop owner's staff accounts are deactivated as well.
     */
    public function destroy(Request $request)
    {
        $request->validate([
            'password' => 'nullable|string',
            'confirmation' => 'nullable|string',
        ]);

        $user = $request->user();

        if ($user->type === 'super admin') {
            return response()->json(['success' => false, 'message' => 'This account cannot be deleted from the app.'], 403);
        }

        $confirmation = strtoupper(trim((string) $request->input('confirmation', '')));
        $hasConfirmation = $confirmation === 'DELETE';

        if (!$hasConfirmation) {
            if (!$request->filled('password')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please type DELETE to confirm account deletion.',
                ], 422);
            }
            if (!Hash::check($request->password, $user->password)) {
                return response()->json(['success' => false, 'message' => 'The password is incorrect.'], 422);
            }
        }

        DB::transaction(function () use ($user) {
            if ($user->type === 'owner') {
                User::where('parent_id', $user->id)
                    ->where('id', '!=', $user->id)
                    ->whereNotIn('type', ['customer', 'super admin'])
                    ->get()
                    ->each(function (User $staff) {
                        $staff->is_active = 0;
                        $staff->save();
                        $staff->tokens()->delete();
                    });
            }

            $user->tokens()->delete();

            $optional = [];
            foreach (['google_id', 'avatar', 'twofa_secret', 'whatsapp_number', 'address', 'city', 'bio'] as $column) {
                if (\Illuminate\Support\Facades\Schema::hasColumn('users', $column)) {
                    $optional[$column] = null;
                }
            }

            $user->forceFill($optional + [
                'name' => 'Deleted user',
                'email' => 'deleted+' . $user->id . '@darzidesk.invalid',
                'password' => Hash::make(Str::random(64)),
                'is_active' => 0,
                'phone_number' => null,
                'profile' => null,
                'fcm_token' => null,
                'remember_token' => null,
            ])->save();
        });

        return response()->json([
            'success' => true,
            'message' => 'Your account has been deleted.',
        ]);
    }
}
