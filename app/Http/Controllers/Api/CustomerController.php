<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PaginatesResponses;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\User;
use App\Models\MeasurementHistory;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    use PaginatesResponses;

    /** Fitting profile fields live on the customers table (customers.user_id = users.id), not on users. */
    private function profileFor(User $user): ?Customer
    {
        return Customer::where('user_id', $user->id)->where('parent_id', parentId())->first();
    }

    private function nextCustomerNumber(): int
    {
        return ((int) Customer::where('parent_id', parentId())->max('customer_id')) + 1;
    }

    private function customerPayload(User $user, ?Customer $profile): array
    {
        return array_merge($user->toArray(), [
            'customer_number' => $profile->customer_id ?? null,
            'body_shape' => $profile->body_shape ?? null,
            'posture_notes' => $profile->posture_notes ?? null,
            'fitting_photo' => $profile->fitting_photo ?? null,
            'notes' => $profile->notes ?? null,
            'city' => $user->city ?? ($profile->city ?? null),
            'address' => $user->address ?? ($profile->address ?? null),
            'gstin' => $profile->gstin ?? null,
            'state_code' => $profile->state_code ?? null,
        ]);
    }

    public function index(Request $request)
    {
        $query = User::where('parent_id', parentId())
            ->where('type', 'customer')
            ->orderBy('id', 'desc');

        // Search by name, phone or email.
        if ($request->filled('search')) {
            $term = $this->likeTerm((string) $request->query('search'));
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('phone_number', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        [$customers, $meta] = $this->fetchList($query);

        return $this->listResponse($customers, $meta);
    }

    public function show($id)
    {
        $customer = User::where('id', $id)
            ->where('parent_id', parentId())
            ->where('type', 'customer')
            ->first();

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Customer not found'], 404);
        }

        $measurementHistory = MeasurementHistory::where('customer_id', $id)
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

        $profile = $this->profileFor($customer);

        return response()->json([
            'success' => true,
            'data' => $this->customerPayload($customer, $profile),
            'fitting_photo_url' => !empty($profile->fitting_photo) ? asset('storage/' . $profile->fitting_photo) : null,
            'measurement_history' => $measurementHistory,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required',
            'email' => 'required|email|unique:users',
            'phone_number' => 'required',
            'body_shape' => 'nullable|string',
            'posture_notes' => 'nullable|string',
            'fitting_photo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:4096',
            'gstin' => ['nullable', 'string', 'max:20', \App\Services\GstCalculator::gstinRule()],
            'state_code' => 'nullable|string|max:2',
        ]);

        $fittingPhotoPath = null;
        if ($request->hasFile('fitting_photo')) {
            $fittingPhotoPath = $request->file('fitting_photo')->store('fitting_photos', 'public');
        }

        $customer = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone_number' => $request->phone_number,
            'city' => $request->city,
            'address' => $request->address,
            // Random password: the customer sets their own through "Forgot password" if they want app access.
            'password' => \Hash::make(\Illuminate\Support\Str::random(40)),
            'type' => 'customer',
            'parent_id' => parentId(),
            'lang' => 'en',
        ]);

        $customerRole = \Spatie\Permission\Models\Role::where('parent_id', parentId())->where('name', 'customer')->first();
        if ($customerRole) {
            $customer->assignRole($customerRole);
        }

        $profile = new Customer();
        $profile->user_id = $customer->id;
        $profile->customer_id = $this->nextCustomerNumber();
        $profile->city = $request->city;
        $profile->address = $request->address;
        $profile->notes = $request->notes;
        $profile->body_shape = $request->body_shape;
        $profile->posture_notes = $request->posture_notes;
        $profile->gstin = \App\Services\GstCalculator::normalizeGstin($request->gstin);
        $profile->state_code = \App\Services\GstCalculator::stateFromGstin($profile->gstin)
            ?? \App\Services\GstCalculator::normalizeStateCode($request->state_code);
        $profile->fitting_photo = $fittingPhotoPath;
        $profile->parent_id = parentId();
        $profile->save();

        return response()->json(['success' => true, 'data' => $this->customerPayload($customer, $profile)]);
    }

    public function update(Request $request, $id)
    {
        $customer = User::where('id', $id)->where('parent_id', parentId())->where('type', 'customer')->first();
        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Customer not found'], 404);
        }

        $request->validate([
            'name' => 'required',
            'email' => 'required|email|unique:users,email,' . $id,
            'body_shape' => 'nullable|string',
            'posture_notes' => 'nullable|string',
            'fitting_photo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:4096',
            'gstin' => ['nullable', 'string', 'max:20', \App\Services\GstCalculator::gstinRule()],
            'state_code' => 'nullable|string|max:2',
        ]);

        $customer->name = $request->name;
        $customer->email = $request->email;
        if ($request->phone_number) $customer->phone_number = $request->phone_number;
        if ($request->has('city')) $customer->city = $request->city;
        if ($request->has('address')) $customer->address = $request->address;
        $customer->save();

        $profile = $this->profileFor($customer);
        if (!$profile) {
            $profile = new Customer();
            $profile->user_id = $customer->id;
            $profile->customer_id = $this->nextCustomerNumber();
            $profile->parent_id = parentId();
        }
        if ($request->has('body_shape')) $profile->body_shape = $request->body_shape;
        if ($request->has('posture_notes')) $profile->posture_notes = $request->posture_notes;
        if ($request->has('notes')) $profile->notes = $request->notes;
        if ($request->has('city')) $profile->city = $request->city;
        if ($request->has('address')) $profile->address = $request->address;
        if ($request->exists('gstin')) $profile->gstin = \App\Services\GstCalculator::normalizeGstin($request->gstin);
        if ($request->exists('state_code')) $profile->state_code = \App\Services\GstCalculator::normalizeStateCode($request->state_code);
        if (!empty($profile->gstin)) $profile->state_code = \App\Services\GstCalculator::stateFromGstin($profile->gstin);
        if ($request->hasFile('fitting_photo')) {
            $profile->fitting_photo = $request->file('fitting_photo')->store('fitting_photos', 'public');
        }
        $profile->save();

        return response()->json(['success' => true, 'message' => 'Customer updated successfully', 'data' => $this->customerPayload($customer, $profile)]);
    }

    public function destroy($id)
    {
        $customer = User::where('id', $id)->where('parent_id', parentId())->where('type', 'customer')->first();
        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Customer not found'], 404);
        }
        Customer::where('user_id', $customer->id)->where('parent_id', parentId())->delete();
        $customer->delete();
        return response()->json(['success' => true, 'message' => 'Customer deleted successfully']);
    }
}
