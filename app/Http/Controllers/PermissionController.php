<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PermissionController extends Controller
{
    /**
     * Permissions are global to the whole platform, so only the super admin may manage them.
     */
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if (!\Auth::check() || \Auth::user()->type !== 'super admin') {
                return redirect()->back()->with('error', __('Permission Denied.'));
            }
            return $next($request);
        });
    }

    public function index()
    {
        $permissionData = Permission::orderBy('id', 'desc')->get();
        return view('user_permission.index', compact('permissionData'));
    }

    public function create()
    {
        $userRoles = Role::orderBy('id', 'desc')->pluck('name','id');
        return view('user_permission.create', compact('userRoles'));
    }

    public function store(Request $request)
    {
        $validator = \Validator::make(
            $request->all(), [
                'title' => 'required',
            ]
        );
        if ($validator->fails()) {
            $messages = $validator->getMessageBag();
            return redirect()->back()->with('error', $messages->first());
        }
        $permissions=explode(',',$request->title);
        foreach ($permissions as $permission){
            $userPermission = new Permission();
            $userPermission->name = $permission;
            $userPermission->save();
            if (!empty($request->user_roles)) {
                foreach ($request->user_roles as $userRole) {
                    $role = Role::find($userRole);
                    if ($role) {
                        $role->givePermissionTo($userPermission);
                    }
                }
            }
        }
        return redirect()->back()->with('success', 'Permission successfully created.');
    }


    public function destroy($id)
    {
        $permission = Permission::findOrFail($id);
        $permission->delete();
        return redirect()->back()->with('success', 'Permission successfully deleted.');
    }
}
