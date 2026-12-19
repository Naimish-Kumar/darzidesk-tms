<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PaginatesResponses;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureApiPermission;
use App\Models\Media;
use App\Models\Order;
use App\Models\ProductionAssignment;
use App\Models\TailorLedger;
use App\Models\User;
use App\Services\MediaAccess;
use App\Services\MediaService;
use App\Services\WorkerTaskService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Worker (tailor) mode: the logged-in worker's task list, completing a task and earnings.
 */
class WorkerController extends Controller
{
    use PaginatesResponses;

    /** API status filter -> production_assignments.status. */
    private const STATUS_MAP = ['pending' => 'pending', 'in_progress' => 'in_progress', 'done' => 'completed'];

    private const STATUS_LABELS = ['pending' => 'Pending', 'in_progress' => 'In Progress', 'completed' => 'Done'];

    /** GET /api/worker/tasks?status=pending|in_progress|done&page=&per_page= */
    public function tasks(Request $request)
    {
        $request->validate(['status' => 'nullable|in:pending,in_progress,done']);
        $user = Auth::user();
        $parentId = (int) parentId();

        $base = ProductionAssignment::withoutGlobalScopes()
            ->where('production_assignments.parent_id', $parentId)
            ->where('production_assignments.worker_id', $user->id);

        $counts = (clone $base)->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        $query = (clone $base)->with(['order.customers', 'order.clothTypes', 'order.productionStage', 'stage']);
        if ($request->filled('status')) {
            $query->where('production_assignments.status', self::STATUS_MAP[$request->status]);
        }
        if ($request->status === 'done') {
            $query->orderByDesc('completed_at')->orderByDesc('id');
        } else {
            // Open work first, then by due date.
            $query->leftJoin('orders', 'orders.id', '=', 'production_assignments.order_id')
                ->select('production_assignments.*')
                ->orderByRaw("CASE WHEN production_assignments.status = 'completed' THEN 1 ELSE 0 END")
                ->orderByRaw('orders.deadline_date IS NULL')
                ->orderBy('orders.deadline_date')
                ->orderBy('production_assignments.id');
        }

        [$rows, $meta] = $this->fetchList($query);

        $orderIds = $rows->pluck('order_id')->filter()->unique()->values();
        $photos = $orderIds->isEmpty() ? collect() : Media::where('parent_id', $parentId)
            ->where('attachable_type', (new Order())->getMorphClass())
            ->whereIn('attachable_id', $orderIds)
            ->orderBy('id')
            ->get()
            ->groupBy('attachable_id');

        $data = $rows->map(function (ProductionAssignment $a) use ($photos) {
            return $this->taskPayload($a, $photos->get($a->order_id, collect()));
        });

        return $this->listResponse($data, $meta, 'data', [
            'counts' => [
                'pending' => (int) ($counts['pending'] ?? 0),
                'in_progress' => (int) ($counts['in_progress'] ?? 0),
                'done' => (int) ($counts['completed'] ?? 0),
            ],
            'currency_symbol' => $this->currencySymbol(),
        ]);
    }

    private function taskPayload(ProductionAssignment $a, $orderPhotos): array
    {
        $order = $a->order;
        $customerName = trim((string) optional(optional($order)->customers)->name);
        $firstName = $customerName === '' ? 'Customer' : explode(' ', $customerName)[0];
        $deadline = $order && $order->deadline_date ? Carbon::parse($order->deadline_date) : null;

        $measurements = collect(is_array(optional($order)->measurement) ? $order->measurement : [])
            ->map(function ($m, $key) {
                if (is_array($m)) {
                    return [
                        'name' => (string) ($m['type'] ?? $m['name'] ?? $key),
                        'value' => (string) ($m['measurement'] ?? $m['value'] ?? ''),
                        'unit' => (string) ($m['unit'] ?? ''),
                    ];
                }
                return ['name' => (string) $key, 'value' => (string) $m, 'unit' => ''];
            })
            ->filter(function ($m) {
                return $m['value'] !== '';
            })
            ->values();

        $stage = $a->stage ?: optional($order)->productionStage;

        return [
            'id' => $a->id,
            'assignment_id' => $a->id,
            'status' => $a->status === 'completed' ? 'done' : $a->status,
            'status_label' => self::STATUS_LABELS[$a->status] ?? ucfirst(str_replace('_', ' ', (string) $a->status)),
            'order_id' => $order ? $order->id : null,
            'order_number' => $order ? $order->order_id : null,
            'customer_first_name' => $firstName,
            'cloth_type' => optional(optional($order)->clothTypes)->title,
            'cloth_type_id' => $order ? $order->cloth_type : null,
            'quantity' => $order ? (int) $order->quantity : null,
            'fabric' => optional($order)->febric,
            'fabric_color' => optional($order)->febric_color,
            'stage' => $stage ? ['id' => $stage->id, 'name' => $stage->name, 'color_code' => $stage->color_code] : null,
            'order_stage' => $order && $order->productionStage ? ['id' => $order->productionStage->id, 'name' => $order->productionStage->name] : null,
            'due_date' => $deadline ? $deadline->format('Y-m-d') : null,
            'is_overdue' => $deadline ? ($a->status !== 'completed' && $deadline->endOfDay()->isPast()) : false,
            'measurements' => $measurements,
            'measurements_summary' => $measurements->map(function ($m) {
                return trim($m['name'] . ': ' . $m['value'] . ' ' . $m['unit']);
            })->implode(', '),
            'instructions' => $a->notes,
            'order_notes' => optional($order)->notes,
            'piece_rate_pay' => round((float) $a->piece_rate_pay, 2),
            'assigned_at' => $a->assigned_at ? Carbon::parse($a->assigned_at)->format('Y-m-d H:i:s') : null,
            'completed_at' => $a->completed_at ? Carbon::parse($a->completed_at)->format('Y-m-d H:i:s') : null,
            'photos_count' => $orderPhotos->count(),
            'photos' => $orderPhotos->take(6)->map(function (Media $m) {
                return ['id' => $m->id, 'kind' => $m->kind, 'thumb_url' => $m->thumbUrl(), 'url' => $m->url()];
            })->values(),
        ];
    }

    /** POST /api/worker/tasks/{assignmentId}/complete  (multipart, optional photo + note) */
    public function complete(Request $request, $assignmentId)
    {
        $user = Auth::user();
        $assignment = ProductionAssignment::withoutGlobalScopes()->where('parent_id', parentId())->find($assignmentId);
        $isOwnTask = $assignment && (int) $assignment->worker_id === (int) $user->id;
        if (!$assignment || (!$isOwnTask && !EnsureApiPermission::allows($user, ['edit order']))) {
            return response()->json(['success' => false, 'message' => 'Task not found'], 404);
        }

        $request->validate([
            'photo' => array_merge(['nullable'], MediaService::fileRules()),
            'note' => 'nullable|string|max:1000',
        ]);

        $order = Order::withoutGlobalScopes()->where('parent_id', parentId())->find($assignment->order_id);

        // Idempotent: completing a done task changes nothing (a retried request does not add the photo again).
        if ($assignment->status === 'completed') {
            return $this->completeResponse($assignment->fresh(['order.customers', 'order.clothTypes', 'order.productionStage', 'stage']), true, null, null, null);
        }

        if ($request->hasFile('photo') && $order && MediaAccess::countFor($order) >= Media::MAX_PER_ITEM) {
            return response()->json([
                'success' => false,
                'code' => 'photo_limit',
                'message' => 'This order already has ' . Media::MAX_PER_ITEM . ' photos.',
            ], 422);
        }

        $photo = null;
        if ($request->hasFile('photo') && $order) {
            try {
                $photo = MediaService::store($request->file('photo'), $order, (int) parentId(), 'finished', $request->input('note'), $user->id);
            } catch (\Throwable $e) {
                Log::warning('Task photo upload failed: ' . $e->getMessage());
                return response()->json(['success' => false, 'message' => 'Could not save the photo. Please try again.'], 422);
            }
        }

        try {
            $result = WorkerTaskService::complete($assignment->id, $request->input('note'));
        } catch (\Throwable $e) {
            if ($photo) {
                $photo->delete();
            }
            throw $e;
        }

        if (!$result['completed']) {
            // Completed by a concurrent request in the meantime.
            if ($photo) {
                $photo->delete();
            }
            return $this->completeResponse($assignment->fresh(['order.customers', 'order.clothTypes', 'order.productionStage', 'stage']), true, null, null, null);
        }

        $assignment = $result['assignment'];
        try {
            $worker = $assignment->worker_id == $user->id ? $user : User::find($assignment->worker_id);
            $stageText = $result['stage'] ? ' Order moved to ' . $result['stage']->name . '.' : '';
            NotificationController::createNotification(
                (int) parentId(),
                'production_task_completed',
                'Task completed',
                ($worker->name ?? 'A worker') . ' completed order #' . ($order->order_id ?? $assignment->order_id) . '.' . $stageText,
                (int) parentId()
            );
        } catch (\Throwable $e) {
            Log::warning('Task completion notification error: ' . $e->getMessage());
        }

        return $this->completeResponse(
            $assignment->fresh(['order.customers', 'order.clothTypes', 'order.productionStage', 'stage']),
            false,
            $result['earning'],
            $result['stage'],
            $photo
        );
    }

    private function completeResponse(ProductionAssignment $assignment, bool $already, $earning, $stage, ?Media $photo)
    {
        $orderPhotos = $assignment->order ? $assignment->order->photos()->get() : collect();

        return response()->json([
            'success' => true,
            'message' => $already ? 'Task was already completed' : 'Task completed',
            'already_completed' => $already,
            'data' => $this->taskPayload($assignment, $orderPhotos),
            'earning' => $earning ? ['id' => $earning->id, 'amount' => round((float) $earning->amount, 2)] : null,
            'order_stage' => $stage ? ['id' => $stage->id, 'name' => $stage->name] : null,
            'photo' => $photo ? $photo->toApi() : null,
        ]);
    }

    /** GET /api/worker/earnings?month=YYYY-MM[&worker_id=] */
    public function earnings(Request $request)
    {
        $request->validate([
            'month' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'worker_id' => 'nullable|integer',
        ]);
        $user = Auth::user();
        $parentId = (int) parentId();

        $worker = $user;
        if ($request->filled('worker_id') && (int) $request->worker_id !== (int) $user->id) {
            if (!EnsureApiPermission::allows($user, ['manage user', 'type=manager'])) {
                return EnsureApiPermission::forbidden();
            }
            $worker = User::where('id', $request->worker_id)
                ->where('parent_id', $parentId)
                ->whereNotIn('type', ['customer', 'super admin'])
                ->first();
            if (!$worker) {
                return response()->json(['success' => false, 'message' => 'Worker not found'], 404);
            }
        }

        $month = $request->input('month') ?: now()->format('Y-m');
        $start = Carbon::createFromFormat('Y-m-d H:i:s', $month . '-01 00:00:00');
        $end = (clone $start)->endOfMonth();

        $completed = ProductionAssignment::withoutGlobalScopes()
            ->with(['order.clothTypes', 'stage'])
            ->where('parent_id', $parentId)
            ->where('worker_id', $worker->id)
            ->where('status', 'completed');

        $monthTasks = (clone $completed)
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('completed_at', [$start, $end])
                    ->orWhere(function ($q2) use ($start, $end) {
                        $q2->whereNull('completed_at')->whereBetween('updated_at', [$start, $end]);
                    });
            })
            ->orderByDesc('completed_at')
            ->get();

        $ledger = TailorLedger::where('parent_id', $parentId)->where('tailor_id', $worker->id);
        $monthLedger = (clone $ledger)->whereIn('type', ['advance', 'settlement'])
            ->whereBetween('created_at', [$start, $end])
            ->orderByDesc('id')
            ->get();

        $monthEarnings = round((float) $monthTasks->sum('piece_rate_pay'), 2);
        $monthAdvances = round((float) $monthLedger->where('type', 'advance')->sum('amount'), 2);
        $monthSettlements = round((float) $monthLedger->where('type', 'settlement')->sum('amount'), 2);

        $totalEarnings = round((float) (clone $completed)->sum('piece_rate_pay'), 2);
        $totalAdvances = round((float) (clone $ledger)->where('type', 'advance')->sum('amount'), 2);
        $totalSettlements = round((float) (clone $ledger)->where('type', 'settlement')->sum('amount'), 2);
        $balance = round($totalEarnings - $totalAdvances - $totalSettlements, 2);

        $entry = function (TailorLedger $t) {
            return [
                'id' => $t->id,
                'amount' => round((float) $t->amount, 2),
                'notes' => $t->notes,
                'date' => $t->created_at ? $t->created_at->format('Y-m-d') : null,
            ];
        };

        return response()->json([
            'success' => true,
            'data' => [
                'worker_id' => $worker->id,
                'worker_name' => $worker->name,
                'month' => $month,
                'currency_symbol' => $this->currencySymbol(),
                // Month figures
                'tasks_completed' => $monthTasks->count(),
                'earnings' => $monthEarnings,
                'advances' => $monthAdvances,
                'settlements' => $monthSettlements,
                'month_net' => round($monthEarnings - $monthAdvances - $monthSettlements, 2),
                // All-time running balance (negative = the worker owes the shop)
                'total_earnings' => $totalEarnings,
                'total_advances' => $totalAdvances,
                'total_settlements' => $totalSettlements,
                'balance' => $balance,
                'net_payable' => max(0, $balance),
                'entries' => $monthTasks->map(function (ProductionAssignment $a) {
                    return [
                        'assignment_id' => $a->id,
                        'order_id' => $a->order_id,
                        'order_number' => optional($a->order)->order_id,
                        'cloth_type' => optional(optional($a->order)->clothTypes)->title,
                        'stage' => optional($a->stage)->name,
                        'amount' => round((float) $a->piece_rate_pay, 2),
                        'completed_at' => $a->completed_at ? Carbon::parse($a->completed_at)->format('Y-m-d H:i:s') : null,
                    ];
                })->values(),
                'advance_entries' => $monthLedger->where('type', 'advance')->map($entry)->values(),
                'settlement_entries' => $monthLedger->where('type', 'settlement')->map($entry)->values(),
            ],
        ]);
    }
}
