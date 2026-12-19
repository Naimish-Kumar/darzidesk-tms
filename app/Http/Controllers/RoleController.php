<?php

namespace App\Http\Controllers;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;


class RoleController extends Controller
{
    /** Roles that are part of the platform and can never be edited or deleted by a shop. */
    private const PROTECTED_ROLES = ['super admin', 'owner', 'customer'];

    public function index()
    {
        if (!\Auth::user()->can('manage role')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $roleData = Role::where('parent_id', parentId())->orderBy('id', 'desc')->get();
        return view('role.index', compact('roleData'));
    }


    public function create()
    {
        if (!\Auth::user()->can('create role')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $permissionList = $this->grantablePermissions();
        return view('role.create', compact('permissionList'));
    }


    public function store(Request $request)
    {
        if (!\Auth::user()->can('create role')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $validator = \Validator::make(
            $request->all(), [
                'title' => 'required|not_in:' . implode(',', self::PROTECTED_ROLES) . '|unique:roles,name,null,id,parent_id,' . parentId(),
                'user_permission' => 'required|array',
            ]
        );
        if ($validator->fails()) {
            $messages = $validator->getMessageBag();
            return redirect()->route('role.index')->with('error', $messages->first());
        }

        $userRole = new Role();
        $userRole->name = $request->title;
        $userRole->parent_id = parentId();
        $userRole->save();
        $userRole->syncPermissions($this->filterGrantable($request->user_permission));

        return redirect()->route('role.index')->with('success', __('Role successfully created.'));
    }


    public function show($id)
    {
        //
    }


    public function edit($id)
    {
        if (!\Auth::user()->can('edit role')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $role = $this->ownRole($id);
        $permissionList = $this->grantablePermissions();

        $assignPermission = $role->permissions;
        $assignPermission = $assignPermission->pluck('id')->toArray();

        return view('role.edit', compact('role', 'permissionList', 'assignPermission'));
    }


    public function update(Request $request, $id)
    {
        if (!\Auth::user()->can('edit role')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $userRole = $this->ownRole($id);

        $validator = \Validator::make(
            $request->all(), [
                'title' => 'required|not_in:' . implode(',', self::PROTECTED_ROLES) . '|unique:roles,name,' . $userRole->id . ',id,parent_id,' . parentId(),
                'user_permission' => 'required|array',
            ]
        );
        if ($validator->fails()) {
            $messages = $validator->getMessageBag();
            return redirect()->route('role.index')->with('error', $messages->first());
        }

        // Only the name may change: guard_name / parent_id are never taken from the request.
        $userRole->name = $request->title;
        $userRole->save();
        $userRole->syncPermissions($this->filterGrantable($request->user_permission));

        return redirect()->route('role.index')->with('success', __('Role successfully updated.'));
    }


    public function destroy($id)
    {
        if (!\Auth::user()->can('delete role')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $userRole = $this->ownRole($id);
        $userRole->delete();
        return redirect()->route('role.index')->with('success', 'Role successfully deleted.');
    }

    /**
     * A role that belongs to the current shop and is not a platform role.
     */
    private function ownRole($id)
    {
        $role = Role::where('parent_id', parentId())->findOrFail($id);
        if (in_array($role->name, self::PROTECTED_ROLES, true)) {
            abort(403, __('This role cannot be changed.'));
        }
        return $role;
    }

    /**
     * Permissions the current user holds; a user can never grant more than they have.
     */
    private function grantablePermissions(): Collection
    {
        $permissionList = new Collection();
        foreach (\Auth::user()->roles as $role) {
            $permissionList = $permissionList->merge($role->permissions);
        }
        return $permissionList->unique('id')->values();
    }

    private function filterGrantable($requested): array
    {
        $allowedIds = $this->grantablePermissions()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $requestedIds = array_map('intval', (array) $requested);
        return Permission::whereIn('id', array_intersect($requestedIds, $allowedIds))->get()->all();
    }

}
