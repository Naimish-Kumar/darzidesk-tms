<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Web branch screens. Branch has no global shop scope, so every query filters on
 * parent_id = parentId(); creating and deleting branches is for the owner or a manager.
 */
class BranchController extends Controller
{
    private function canManageBranches(): bool
    {
        return in_array(\Auth::user()->type, ['owner', 'manager', 'super admin'], true);
    }

    private function denied()
    {
        return redirect()->route('branches.index')->with('error', __('Permission denied.'));
    }

    /** Staff and managers of the current shop (candidates for branch manager). */
    private function shopManagers()
    {
        $shopId = parentId();

        return User::where(function ($q) use ($shopId) {
            $q->where('parent_id', $shopId)->orWhere('id', $shopId);
        })->whereNotIn('type', ['customer', 'super admin'])->get();
    }

    public function index(Request $request)
    {
        $query = Branch::where('parent_id', parentId());

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $branches = $query->with('manager')->get();
        $totalBranches = $branches->count();
        $activeBranches = $branches->where('is_active', 1)->count();
        $totalStaff = User::where('parent_id', parentId())
            ->whereNotIn('type', ['customer', 'owner', 'super admin'])
            ->count();

        return view('branch.index', compact('branches', 'totalBranches', 'activeBranches', 'totalStaff'));
    }

    public function createStep1()
    {
        if (!$this->canManageBranches()) {
            return $this->denied();
        }
        return view('branch.create-step1');
    }

    public function storeStep1(Request $request)
    {
        if (!$this->canManageBranches()) {
            return $this->denied();
        }
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:500',
        ]);

        session(['branch_draft' => $validated]);

        return redirect()->route('branches.create.step2');
    }

    public function createStep2()
    {
        if (!$this->canManageBranches()) {
            return $this->denied();
        }
        $draft = session('branch_draft', []);
        $managers = $this->shopManagers();
        return view('branch.create-step2', compact('draft', 'managers'));
    }

    public function storeStep2(Request $request)
    {
        if (!$this->canManageBranches()) {
            return $this->denied();
        }
        $validated = $request->validate([
            'manager_id' => 'nullable|integer',
            'operating_hours' => 'nullable|string|max:255',
            'capacity' => 'nullable|numeric',
        ]);

        // The branch manager must be a member of this shop.
        if (!empty($validated['manager_id']) && !$this->shopManagers()->contains('id', (int) $validated['manager_id'])) {
            return redirect()->back()->with('error', __('Manager not found.'));
        }

        $draft = session('branch_draft', []);
        session(['branch_draft' => array_merge($draft, $validated)]);

        return redirect()->route('branches.create.step3');
    }

    public function createStep3()
    {
        if (!$this->canManageBranches()) {
            return $this->denied();
        }
        $draft = session('branch_draft', []);
        $manager = !empty($draft['manager_id']) ? $this->shopManagers()->firstWhere('id', (int) $draft['manager_id']) : null;
        return view('branch.create-step3', compact('draft', 'manager'));
    }

    public function storeStep3(Request $request)
    {
        if (!$this->canManageBranches()) {
            return $this->denied();
        }
        $draft = session('branch_draft', []);

        if (empty($draft['name'])) {
            return redirect()->route('branches.create.step1')->with('error', 'Please fill in branch basic details first.');
        }

        Branch::create([
            'name' => $draft['name'],
            'code' => $draft['code'] ?? 'BR-'.rand(100, 999),
            'address' => $draft['address'] ?? null,
            'phone' => $draft['phone'] ?? null,
            'manager_id' => (!empty($draft['manager_id']) && $this->shopManagers()->contains('id', (int) $draft['manager_id']))
                ? (int) $draft['manager_id'] : null,
            'is_active' => 1,
            'parent_id' => parentId(),
        ]);

        session()->forget('branch_draft');

        return redirect()->route('branches.index')->with('success', 'Branch created successfully.');
    }

    public function destroy($id)
    {
        if (!$this->canManageBranches()) {
            return $this->denied();
        }
        $branch = Branch::where('parent_id', parentId())->findOrFail($id);
        $branch->delete();

        return redirect()->route('branches.index')->with('success', 'Branch deleted successfully.');
    }
}
