<?php

namespace App\Http\Controllers;

use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Illuminate\Http\Request;

class RolesManagementController extends Controller
{
    use \App\Http\Controllers\Concerns\GuardsWebPermission;

    public function __construct()
    {
        $this->guardWith(['manage role']);
    }

    public function index()
    {
        // Only this shop's roles (roles.parent_id), never other shops'.
        $roles = Role::where('parent_id', parentId())->orderBy('id')->get();
        $permissions = Permission::all();

        return view('roles.index', compact('roles', 'permissions'));
    }

    public function store(Request $request)
    {
        if (!\App\Http\Middleware\EnsureApiPermission::allows($request->user(), ['create role'])) {
            return redirect()->route('roles.index')->with('error', __('Permission Denied.'));
        }

        $request->validate([
            'name' => 'required|string|max:255|not_in:super admin,owner,customer|unique:roles,name,null,id,parent_id,' . parentId(),
        ]);

        $role = new Role();
        $role->forceFill(['name' => $request->name, 'guard_name' => 'web', 'parent_id' => parentId()])->save();

        return redirect()->route('roles.index')->with('success', 'Role created successfully.');
    }
}
