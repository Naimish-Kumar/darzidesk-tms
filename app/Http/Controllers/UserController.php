<?php

namespace App\Http\Controllers;

use App\Models\LoggedHistory;
use App\Models\Notification;
use App\Models\PackageTransaction;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{

    /**
     * Load a user that belongs to the current shop (super admin may load any user).
     */
    private function tenantUser($id)
    {
        $user = User::findOrFail($id);
        if (\Auth::user()->type != 'super admin' && (int) $user->parent_id !== (int) parentId()) {
            abort(404);
        }
        return $user;
    }

    /**
     * A role the current shop is allowed to give to its staff: it must be one of the
     * shop's own roles and never a platform role (super admin / owner / customer).
     */
    private function assignableRole($roleId)
    {
        $query = Role::where('parent_id', parentId())->whereNotIn('name', ['super admin', 'owner', 'customer']);
        return !empty($roleId) ? $query->where('id', $roleId)->first() : $query->where('name', 'employee')->first();
    }

    public function index()
    {
        if (\Auth::user()->can('manage user')) {
            if (\Auth::user()->type == 'super admin') {
                $users = User::where('parent_id', parentId())->where('type', 'owner')->orderBy('id', 'desc')->get();
                return view('user.index', compact('users'));
            } else {
                $users = User::where('parent_id', '=', parentId())->whereNotIn('type', ['customer']);
                if (\Auth::user()->type == 'manager') {
                    $users->where('type', 'employee');
                }
                $users = $users->orderBy('id', 'desc')->get();
                return view('user.index', compact('users'));
            }
        } else {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
    }

    public function create()
    {
        $userRoles = Role::where('parent_id', parentId())->whereNotIn('name', ['customer']);
        if (\Auth::user()->type == 'manager') {
            $userRoles->where('name', 'employee');
        }
        $userRoles = $userRoles->get()->pluck('name', 'id');
        return view('user.create', compact('userRoles'));
    }

    public function store(Request $request)
    {
        if (\Auth::user()->can('create user')) {
            if (\Auth::user()->type == 'super admin') {
                $validator = \Validator::make(
                    $request->all(),
                    [
                        'name' => 'required',
                        'email' => 'required|email|unique:users',
                        'password' => 'required|min:6',
                    ]
                );
                if ($validator->fails()) {
                    $messages = $validator->getMessageBag();

                    return redirect()->back()->with('error', $messages->first());
                }

                $user = new User();
                $user->name = $request->name;
                $user->email = $request->email;
                $user->password = \Hash::make($request->password);
                $user->phone_number = $request->phone_number;
                $user->type = 'owner';
                $user->profile = 'avatar.png';
                $user->lang = 'english';
                $user->subscription = 1;
                $user->parent_id = parentId();
                $user->email_verified_at = now();
                $user->save();
                $userRole = Role::findByName('owner');
                $user->assignRole($userRole);
                defaultTemplate($user->id);
                defaultCustomerCreate($user->id);
                defaultEmployeeCreate($user->id);

                if ($request->hasFile('profile')) {
                    $tenantFileName = $request->file('profile')->hashName();
                    $request->file('profile')->storeAs('upload/profile/', $tenantFileName);
                    $user->profile = $tenantFileName;
                    $user->save();
                }

                $module = 'owner_create';
                $setting = settings();
                $errorMessage = '';
                if (!empty($user)) {
                    $data['subject'] = 'New User Created';
                    $data['module'] = $module;
                    $data['password'] = $request->password;
                    $data['name'] = $request->name;
                    $data['email'] = $request->email;
                    $data['url'] = env('APP_URL');
                    $data['logo'] = $setting['company_logo'];
                    $to = $user->email;
                    $response = commonEmailSend($to, $data);
                    if ($response['status'] == 'error') {
                        $errorMessage = $response['message'];
                    }
                }

                return redirect()->route('users.index')->with('success', __('User successfully created.') . $errorMessage);
            } else {

                $rules = [
                    'name' => 'required',
                    'email' => 'required|email|unique:users',
                    'password' => 'required|min:6',
                ];
                $validator = \Validator::make($request->all(), $rules);
                if ($validator->fails()) {
                    $messages = $validator->getMessageBag();

                    return redirect()->back()->with('error', $messages->first());
                }

                $pricing_feature_settings = getSettingsValByIdName(1, 'pricing_feature');
                $ids = parentId();
                $authUser = User::find($ids);
                $subscription = Subscription::find($authUser->subscription);

                if ($pricing_feature_settings == 'on' && $subscription) {
                    $totalUser = $authUser->totalUser();
                    if ($totalUser >= $subscription->user_limit && $subscription->user_limit != 0) {
                        return redirect()->back()->with('error', __('Your user limit is over, please upgrade your subscription.'));
                    }
                }

                if ($subscription) {
                    $totalEmployee = $authUser->totalEmployee();
                    if ($totalEmployee >= $subscription->employee_limit && $subscription->employee_limit != 0) {
                        return redirect()->back()->with('error', __('Your employee limit is over, please upgrade your subscription.'));
                    }
                }
                $userRole = $this->assignableRole($request->role);

                if (!$userRole) {
                    return redirect()->back()->with('error', __('Role not found.'));
                }

                if (\Auth::user()->type == 'manager' && $userRole->name != 'employee') {
                    return redirect()->back()->with('error', __('Permission Denied.'));
                }
                $user = new User();
                $user->name = $request->name;
                $user->email = $request->email;
                $user->phone_number = $request->phone_number;
                $user->password = \Hash::make($request->password);
                $user->type = $userRole->name;
                $user->email_verified_at = now();
                $user->profile = 'avatar.png';
                $user->lang = 'english';
                $user->parent_id = parentId();
                $user->save();
                $user->assignRole($userRole);

                if ($request->hasFile('profile')) {
                    $tenantFileName = $request->file('profile')->hashName();
                    $request->file('profile')->storeAs('upload/profile/', $tenantFileName);
                    $user->profile = $tenantFileName;
                    $user->save();
                }

                $module = 'user_create';
                $notification = Notification::where('parent_id', parentId())->where('module', $module)->first();
                $notification->password = $request->password;
                $setting = settings();
                $errorMessage = '';
                if (!empty($notification) && $notification->enabled_email == 1) {
                    $notification_responce = MessageReplace($notification, $user->id);
                    $data['subject'] = $notification_responce['subject'];
                    $data['message'] = $notification_responce['message'];
                    $data['module'] = $module;
                    $data['password'] = $request->password;
                    $data['logo'] = $setting['company_logo'];
                    $to = $user->email;

                    if (!empty($notification) && $notification->enabled_email == 1) {
                        $response = commonEmailSend($to, $data);
                        if ($response['status'] == 'error') {
                            $errorMessage = $response['message'];
                        }
                    }

                    if (!empty($notification) && $notification->enabled_sms == 1 && !empty($notification->sms_message)) {
                        $twilio_sid = getSettingsValByName('twilio_sid');
                        if (!empty($twilio_sid)) {
                            send_twilio_msg($request->phone_number, $notification_responce['sms_message']);
                        }
                    }
                }

                return redirect()->route('users.index')->with('success', __('User successfully created.') . '</br>' . $errorMessage);
            }
        } else {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
    }


    public function show($id)
    {
        try {
            $id = decrypt($id);
        } catch (\Exception $e) {
            abort(404);
        }

        if (!\Auth::user()->can('show user')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $user = $this->tenantUser($id);

        if (!\Auth::user()->can('show user')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        } else {
            $settings = settings();
            $transactions = PackageTransaction::where('user_id', $user->id)->orderBy('created_at', 'DESC')->get();
            $subscriptions = Subscription::get();
            return view('user.show', compact('user', 'transactions', 'settings', 'subscriptions'));
        }
    }

    public function edit($id)
    {
        if (!\Auth::user()->can('edit user')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $id = decrypt($id);
        $user = $this->tenantUser($id);
        if (\Auth::user()->type == 'manager' && $user->type != 'employee') {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $userRoles = Role::where('parent_id', '=', parentId())->whereNotIn('name', ['customer']);
        if (\Auth::user()->type == 'manager') {
            $userRoles->where('name', 'employee');
        }
        $userRoles = $userRoles->get()->pluck('name', 'id');

        return view('user.edit', compact('user', 'userRoles'));
    }

    public function update(Request $request, $id)
    {
        $id = decrypt($id);

        if (\Auth::user()->can('edit user')) {
            if (\Auth::user()->type == 'super admin') {
                $user = User::findOrFail($id);

                $validator = \Validator::make(
                    $request->all(),
                    [
                        'name' => 'required',
                        'email' => 'required|email|unique:users,email,' . $id,
                    ]
                );
                if ($validator->fails()) {
                    $messages = $validator->getMessageBag();

                    return redirect()->back()->with('error', $messages->first());
                }

                $userData = $request->all();
                $user->fill($userData)->save();

                if ($request->hasFile('profile')) {
                    $tenantFileName = $request->file('profile')->hashName();
                    $request->file('profile')->storeAs('upload/profile/', $tenantFileName);
                    $user->profile = $tenantFileName;
                    $user->save();
                }

                return redirect()->route('users.index')->with('success', 'User successfully updated.');
            } else {


                $rules = [
                    'name' => 'required',
                    'email' => 'required|email|unique:users,email,' . $id,
                ];
                $validator = \Validator::make($request->all(), $rules);
                if ($validator->fails()) {
                    $messages = $validator->getMessageBag();

                    return redirect()->back()->with('error', $messages->first());
                }

                $user = $this->tenantUser($id);
                if (\Auth::user()->type == 'manager' && $user->type != 'employee') {
                    return redirect()->back()->with('error', __('Permission Denied.'));
                }
                if ($user->type == 'owner') {
                    return redirect()->back()->with('error', __('The shop owner account cannot be changed here.'));
                }

                $userRole = $this->assignableRole($request->role);

                if (!$userRole) {
                    return redirect()->back()->with('error', __('Role not found.'));
                }

                if (\Auth::user()->type == 'manager' && $userRole->name != 'employee') {
                    return redirect()->back()->with('error', __('Permission Denied.'));
                }
                $user->name = $request->name;
                $user->email = $request->email;
                $user->phone_number = $request->phone_number;
                $user->type = $userRole->name;
                $user->save();

                if ($request->hasFile('profile')) {
                    $tenantFileName = $request->file('profile')->hashName();
                    $request->file('profile')->storeAs('upload/profile/', $tenantFileName);
                    $user->profile = $tenantFileName;
                    $user->save();
                }

                $user->roles()->sync($userRole);
                return redirect()->route('users.index')->with('success', 'User successfully updated.');
            }
        } else {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
    }

    public function destroy($id)
    {

        if (\Auth::user()->can('delete user')) {
            $id = decrypt($id);
            $user = $this->tenantUser($id);
            if (\Auth::user()->type == 'manager' && $user->type != 'employee') {
                return redirect()->back()->with('error', __('Permission Denied.'));
            }
            if ($user->type == 'super admin' || $user->id === \Auth::id()) {
                return redirect()->back()->with('error', __('This account cannot be deleted.'));
            }
            if ($user->type == 'owner' && \Auth::user()->type !== 'super admin') {
                return redirect()->back()->with('error', __('Owner cannot be deleted.'));
            }
            $user->delete();

            return redirect()->route('users.index')->with('success', __('User successfully deleted.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }

    public function loggedHistory()
    {
        $ids = parentId();
        $authUser = User::find($ids);
        $subscription = Subscription::find($authUser->subscription);

        if (\Auth::user()->can('manage logged history') && $subscription->enabled_logged_history == 1) {
            $histories = LoggedHistory::where('parent_id', parentId())->get();
            return view('logged_history.index', compact('histories'));
        } else {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
    }

    public function loggedHistoryShow($id)
    {
        if (\Auth::user()->can('manage logged history')) {
            $histories = LoggedHistory::where('parent_id', parentId())->findOrFail($id);
            return view('logged_history.show', compact('histories'));
        } else {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
    }

    public function loggedHistoryDestroy($id)
    {
        if (\Auth::user()->can('delete logged history')) {
            $histories = LoggedHistory::where('parent_id', parentId())->findOrFail($id);
            $histories->delete();
            return redirect()->back()->with('success', 'Logged history succefully deleted.');
        } else {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
    }
}
