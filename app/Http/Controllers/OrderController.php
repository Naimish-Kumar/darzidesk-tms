<?php

namespace App\Http\Controllers;

use App\Models\ClothType;
use App\Models\Measurement;
use App\Models\Notification;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class OrderController extends Controller
{
    private function getUserOrders()
    {
        if (\Auth::user()->type == 'customer') {
            return Order::with(['customers', 'clothTypes', 'users', 'invoices'])
                ->where('customer_id', \Auth::user()->id)
                ->orderBy('id', 'desc')
                ->get();
        } elseif (\Auth::user()->type == 'employee') {
            return Order::with(['customers', 'clothTypes', 'users', 'invoices'])
                ->where('responsible', \Auth::user()->id)
                ->orderBy('id', 'desc')
                ->get();
        } else {
            return Order::with(['customers', 'clothTypes', 'users', 'invoices'])
                ->orderBy('id', 'desc')
                ->get();
        }
    }

    public function index()
    {
        if (!\Auth::user()->can('manage order')) {
            return redirect()->back()->with('error', __('Permission denied.'));
        }

        $orders = $this->getUserOrders();
        return view('order.index', compact('orders'));
    }

    // Kanban view
    public function kanban()
    {
        if (!\Auth::user()->can('manage order')) {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
        $orders = $this->getUserOrders();

        // Group orders by status
        $statuses = Order::$status;
        $kanbanData = [];
        foreach ($statuses as $key => $label) {
            $kanbanData[$key] = $orders->where('status', $key);
        }
        return view('order.kanban', compact('kanbanData', 'statuses'));
    }

    public function create()
    {
        if (\Auth::user()->can('create order')) {
            $customer = User::where('parent_id', parentId())->where('type', 'customer')->get()->pluck('name', 'id');
            $customer->prepend(__('Select Customer'), '');

            $user = User::where('parent_id', parentId())->where('type', '!=', 'customer')->get()->pluck('name', 'id');
            $user->prepend(__('Select User'), '');

            $clothType = ClothType::where('parent_id', parentId())->get()->pluck('title', 'id');
            $clothType->prepend(__('Select Cloth Type'), '');
            $orderNumber = $this->orderNumber();
            $status = Order::$status;
            $gender = ClothType::$gender;
            return view('order.create', compact('clothType', 'orderNumber', 'clothType', 'user', 'customer', 'status', 'gender'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }

    public function store(Request $request)
    {
        if (\Auth::user()->can('create order')) {
            $validator = \Validator::make(
                $request->all(),
                [
                    'order_id' => 'required',
                    'customer_id' => 'required',
                    'order_date' => 'required',
                    'deadline_date' => 'required',
                    'quantity' => 'required',
                    'febric' => 'required',
                    'febric_color' => 'required',
                    'responsible' => 'required',
                    'cloth_type' => 'required',
                ]
            );
            if ($validator->fails()) {
                $messages = $validator->getMessageBag();
                return redirect()->back()->with('error', $messages->first())->withInput();
            }

            $types = $request->input('type', []);
            $measurements = $request->input('measurement', []);
            $units = $request->input('unit', []);
            $measurementDetail = [];

            if (is_array($types)) {
                foreach ($types as $index => $type) {
                    if (!empty($type)) {
                        $measurementDetail[] = [
                            'type' => $type,
                            'measurement' => $measurements[$index] ?? '',
                            'unit' => $units[$index] ?? '',
                        ];
                    }
                }
            }

            // Number allocation and insert share one transaction (DocumentNumber serialises per shop);
            // the number shown on the form is kept when it is still free.
            $order = \App\Services\DocumentNumber::createOrder((int) parentId(), function (int $number) use ($request, $measurementDetail) {
                $order = new Order();
                $order->parent_id = parentId();
                $order->order_id = $number;
                $order->tracking_token = \Illuminate\Support\Str::random(16);
                $order->customer_id = $request->customer_id;
                $order->order_date = $request->order_date;
                $order->deadline_date = $request->deadline_date;
                $order->quantity = $request->quantity;
                $order->febric = $request->febric;
                $order->febric_color = $request->febric_color;
                $order->gender = $request->gender;
                $order->cloth_type = $request->cloth_type;
                $order->status = (!empty($request->status) && array_key_exists($request->status, Order::$status) && $request->status !== 'delivered')
                    ? $request->status
                    : 'pending';
                $order->notes = $request->notes;
                $order->responsible = !empty($request->responsible) ? $request->responsible : 0;
                $order->measurement = $measurementDetail;
                $firstStage = \App\Models\ProductionStage::where('parent_id', parentId())->orderBy('order_index', 'asc')->first();
                if ($firstStage) {
                    $order->production_stage_id = $firstStage->id;
                }
                $order->save();

                return $order;
            }, $request->order_id);

            // Automatic Fabric Inventory Deduction on Order Creation
            if (!empty($request->febric)) {
                $material = \App\Models\Material::where('parent_id', parentId())->where(function($q) use ($request) {
                    $q->where('name', 'LIKE', '%' . $request->febric . '%')
                      ->orWhere('code', 'LIKE', '%' . $request->febric . '%');
                })->first();

                $available = $material ? max(0, (float) $material->quantity) : 0;
                if ($material && $available > 0) {
                    // Never deduct more than is in stock, and record only what was really taken.
                    $usedQty = min(max(0, floatval($request->quantity ?? 1)), $available);
                    $material->quantity = max(0, $available - $usedQty);
                    $material->save();

                    \App\Models\OrderMaterialUsage::create([
                        'order_id' => $order->id,
                        'material_id' => $material->id,
                        'quantity_used' => $usedQty,
                        'cost' => $usedQty * $material->unit_cost,
                    ]);
                }
            }

            // Format measurement details string for notifications
            $measurementDetails = "";
            foreach ($measurementDetail as $service) {
                $measurementDetails .= $service['type'] . ': ' . $service['measurement'] . " (" . $service['unit'] . ")<br>";
            }

            if ($request->hasFile('fabric_attachment')) {
                $tenantFileName = $request->file('fabric_attachment')->hashName();
                $request->file('fabric_attachment')->storeAs('upload/fabric_attachment/', $tenantFileName);
                $order->fabric_attachment = $tenantFileName;
                $order->save();
            }
            if ($request->hasFile('sewing_pattern')) {
                $tenantFileName = $request->file('sewing_pattern')->hashName();
                $request->file('sewing_pattern')->storeAs('upload/sewing_pattern/', $tenantFileName);
                $order->sewing_pattern = $tenantFileName;
                $order->save();
            }

            $module = 'order_create';
            $notification = Notification::where('parent_id', parentId())->where('module', $module)->first();
            $setting = settings();
            $errorMessage = '';

            if (!empty($notification)) {
                $notification->measurement = $measurementDetails;
                $notificationResponse = MessageReplace($notification, $order->id);

                if ($notification->enabled_email == 1 && !empty($order->customers->email)) {
                    $data['subject'] = $notificationResponse['subject'];
                    $data['message'] = $notificationResponse['message'];
                    $data['module'] = $module;
                    $data['logo'] = $setting['company_logo'];
                    $to = $order->customers->email;

                    $response = commonEmailSend($to, $data);
                    if ($response['status'] == 'error') {
                        $errorMessage = $response['message'];
                    }
                }

                if ($notification->enabled_sms == 1 && !empty($notification->sms_message) && !empty($order->customers->phone_number)) {
                    $twilio_sid = getSettingsValByName('twilio_sid');
                    if (!empty($twilio_sid)) {
                        send_twilio_msg($order->customers->phone_number, $notificationResponse['sms_message']);
                    }
                }
            }

            $module = 'order_assign';
            $notification = Notification::where('parent_id', parentId())->where('module', $module)->first();

            if (!empty($notification)) {
                $notification->measurement = $measurementDetails;
                $notificationResponse = MessageReplace($notification, $order->id);

                if ($notification->enabled_email == 1 && !empty($order->users->email)) {
                    $data['subject'] = $notificationResponse['subject'];
                    $data['message'] = $notificationResponse['message'];
                    $data['module'] = $module;
                    $data['logo'] = $setting['company_logo'];
                    $to = $order->users->email;

                    $response = commonEmailSend($to, $data);
                    if ($response['status'] == 'error') {
                        $errorMessage = $response['message'];
                    }
                }

                if ($notification->enabled_sms == 1 && !empty($notification->sms_message) && !empty($order->users->phone_number)) {
                    $twilio_sid = getSettingsValByName('twilio_sid');
                    if (!empty($twilio_sid)) {
                        send_twilio_msg($order->users->phone_number, $notificationResponse['sms_message']);
                    }
                }
            }

            return redirect()->route('order.index')->with('success', __('Order successfully created.') . ($errorMessage ? '</br>' . $errorMessage : ''));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }

    public function show($ids)
    {
        if (\Auth::user()->can('show order')) {
            $id = Crypt::decrypt($ids);
            $order = Order::find($id);

            return view('order.show', compact('order'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }

    public function edit($ids)
    {
        if (\Auth::user()->can('edit order')) {
            $id = Crypt::decrypt($ids);
            $order = Order::find($id);

            $customer = User::where('parent_id', parentId())->where('type', 'customer')->get()->pluck('name', 'id');
            $customer->prepend(__('Select Customer'), '');

            $user = User::where('parent_id', parentId())->where('type', '!=', 'customer')->get()->pluck('name', 'id');
            $user->prepend(__('Select User'), '');

            $clothType = ClothType::where('parent_id', parentId())->get()->pluck('title', 'id');
            $clothType->prepend(__('Select Cloth Type'), '');
            $orderNumber = $order->order_id;
            $status = Order::$status;
            $gender = ClothType::$gender;
            return view('order.edit', compact('clothType', 'orderNumber', 'clothType', 'user', 'customer', 'order', 'status', 'gender'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }

    public function update(Request $request, $id)
    {
        if (\Auth::user()->can('edit order')) {
            $validator = \Validator::make(
                $request->all(),
                [
                    'order_id' => 'required',
                    'customer_id' => 'required',
                    'order_date' => 'required',
                    'deadline_date' => 'required',
                    'quantity' => 'required',
                    'febric' => 'required',
                    'responsible' => 'required',
                    'measurement' => 'required',
                    'cloth_type' => 'required',
                    'type.*' => 'required',
                    'measurement.*' => 'required',
                    'unit.*' => 'required',
                    'status' => 'nullable|in:' . implode(',', array_keys(Order::$status)),
                ]
            );
            if ($validator->fails()) {
                $messages = $validator->getMessageBag();
                return redirect()->back()->with('error', $messages->first());
            }

            $types = $request->input('type');
            $measurements = $request->input('measurement');
            $units = $request->input('unit');
            $measurementDetail = [];
            foreach ($types as $index => $type) {
                $measurementDetail[] = [
                    'type' => $type,
                    'measurement' => $measurements[$index],
                    'unit' => $units[$index],
                ];
            }

            $id = decrypt($id);
            $order = Order::findOrFail($id);
            $oldStatus = $order->status;
            $newStatus = !empty($request->status) ? $request->status : $oldStatus;
            if ($newStatus === 'delivered' && $oldStatus !== 'delivered' && empty($order->invoice)) {
                return redirect()->back()->with('error', __('This order cannot be manually marked as Delivered. Please create the invoice first.'));
            }
            if (is_numeric($request->order_id) && (int) $request->order_id !== (int) $order->order_id
                && \App\Services\DocumentNumber::isTaken(\App\Services\DocumentNumber::ORDER, (int) $order->parent_id, $request->order_id, $order->id)) {
                return redirect()->back()->with('error', __('This order number is already used by another order.'))->withInput();
            }
            $order->order_id = $request->order_id;
            $order->customer_id = $request->customer_id;
            $order->order_date = $request->order_date;
            $order->deadline_date = $request->deadline_date;
            $order->quantity = $request->quantity;
            $order->febric = $request->febric;
            $order->febric_color = $request->febric_color;
            $order->gender = $request->gender;
            $order->cloth_type = $request->cloth_type;
            $order->status = $newStatus;
            $order->notes = $request->notes;
            $order->responsible = !empty($request->responsible) ? $request->responsible : 0;
            $order->measurement = $measurementDetail;
            $order->save();
            if ($request->hasFile('fabric_attachment')) {
                $tenantFileName = $request->file('fabric_attachment')->hashName();
                $request->file('fabric_attachment')->storeAs('upload/fabric_attachment/', $tenantFileName);
                $order->fabric_attachment = $tenantFileName;
                $order->save();
            }
            if ($request->hasFile('sewing_pattern')) {
                $tenantFileName = $request->file('sewing_pattern')->hashName();
                $request->file('sewing_pattern')->storeAs('upload/sewing_pattern/', $tenantFileName);
                $order->sewing_pattern = $tenantFileName;
                $order->save();
            }
            if ($oldStatus != $newStatus) {
                $module = 'order_status_update';
                $notification = Notification::where('parent_id', parentId())->where('module', $module)->first();
                $setting = settings();
                $errorMessage = '';

                if (!empty($notification)) {
                    $measurementDetails = '';
                    foreach ($measurementDetail as $service) {
                        $measurementDetails .= $service['type'] . ': ' . $service['measurement'] . ' (' . $service['unit'] . ')<br>';
                    }
                    $notification->measurement = $measurementDetails;
                    $notificationResponse = MessageReplace($notification, $order->id);

                    if ($notification->enabled_email == 1 && !empty($order->customers->email)) {
                        $data['subject'] = $notificationResponse['subject'];
                        $data['message'] = $notificationResponse['message'];
                        $data['module'] = $module;
                        $data['logo'] = $setting['company_logo'];
                        $to = $order->customers->email;

                        $response = commonEmailSend($to, $data);
                        if ($response['status'] == 'error') {
                            $errorMessage = $response['message'];
                        }
                    }

                    if ($notification->enabled_sms == 1 && !empty($notification->sms_message) && !empty($order->customers->phone_number)) {
                        $twilio_sid = getSettingsValByName('twilio_sid');
                        if (!empty($twilio_sid)) {
                            send_twilio_msg($order->customers->phone_number, $notificationResponse['sms_message']);
                        }
                    }
                }
            }
            return redirect()->route('order.index')->with('success', __('Order successfully updated.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }

    public function destroy($id)
    {
        if (\Auth::user()->can('delete order')) {
            $id = decrypt($id);
            $order = Order::find($id);
            $order->delete();
            return redirect()->back()->with('success', 'Order successfully deleted.');
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }

    public function orderNumber()
    {
        // Preview only: the number is allocated again (collision-safe) when the order is saved.
        return \App\Services\DocumentNumber::peek(\App\Services\DocumentNumber::ORDER, (int) parentId());

    }

    public function customerMeasurement(Request $request)
    {
        $measurement = null;
        if (!empty($request->customer_id) && !empty($request->cloth_type_id)) {
            $measurement = Measurement::where('cloth_type', $request->cloth_type_id)
                ->where('customer', $request->customer_id)
                ->first();
        }

        if ($measurement && !empty($measurement->measurement_detail)) {
            $details = is_array($measurement->measurement_detail)
                ? $measurement->measurement_detail
                : json_decode($measurement->measurement_detail, true);

            $formatted = [];
            if (is_array($details)) {
                foreach ($details as $k => $v) {
                    if (is_array($v)) {
                        $formatted[] = $v;
                    } else {
                        $formatted[] = [
                            'type' => $k,
                            'measurement' => $v,
                            'unit' => 'Inches'
                        ];
                    }
                }
            }
            if (!empty($formatted)) {
                return response()->json($formatted);
            }
        }

        // Fallback: Default cloth measure types for this cloth_type_id
        $formatted = [];
        if (!empty($request->cloth_type_id)) {
            $measureTypes = \App\Models\ClothMeasureType::where('cloth_type_id', $request->cloth_type_id)->get();
            foreach ($measureTypes as $mt) {
                $unitName = $mt->unitModel ? $mt->unitModel->unit : 'Inches';
                $formatted[] = [
                    'type' => $mt->title,
                    'measurement' => '',
                    'unit' => $unitName
                ];
            }
        }

        if (empty($formatted)) {
            $formatted = [
                ['type' => 'Chest', 'measurement' => '', 'unit' => 'Inches'],
                ['type' => 'Waist', 'measurement' => '', 'unit' => 'Inches'],
                ['type' => 'Length', 'measurement' => '', 'unit' => 'Inches'],
                ['type' => 'Shoulder', 'measurement' => '', 'unit' => 'Inches'],
            ];
        }

        return response()->json($formatted);
    }

    public function todayOrder()
    {
        if (\Auth::user()->can('manage today order')) {
            $orders = Order::where('parent_id', parentId())->where('order_date', date('Y-m-d'))->get();
            return view('order.today_order', compact('orders'));
        } else {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
    }

    public function todayDelivery()
    {
        if (\Auth::user()->can('manage today order delivery')) {
            $orders = Order::where('parent_id', parentId())->where('deadline_date', date('Y-m-d'))->get();
            return view('order.today_delivery', compact('orders'));
        } else {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
    }

    public function calendar()
    {
        if (\Auth::user()->can('manage order calendar')) {
            $orders = Order::where('parent_id', parentId())->get();
            $eventData = $currentMonth = [];
            foreach ($orders as $order) {
                $customer = !empty($order->customers) ? $order->customers->name : '';
                $orderId = orderPrefix() . $order->order_id;
                $event = [
                    'title' => $orderId . ' - ' . $customer,
                    'start' => date("Y-m-d", strtotime($order->order_date)),
                    'urls' => route('order.show', Crypt::encrypt($order->id)),
                    'registration_date' => dateFormat($order->deadline_date),
                    'status' => !empty($order->status) ? $order->status : '-',
                ];
                $eventData[] = $event;

                $currentMonthEvent = [
                    'title' => $orderId . ' - ' . $customer,
                    'order_date' => dateFormat($order->order_date),
                    'registration_date' => dateFormat($order->deadline_date),
                    'url' => route('order.show', Crypt::encrypt($order->id)),
                    'status' => !empty($order->status) ? $order->status : '-',
                ];
                $currentMonth[] = $currentMonthEvent;
            }
        } else {
            return redirect()->back()->with('error', __('Permission Denied!'));
        }
        return view('order.calendar', compact('orders', 'eventData', 'currentMonth'));
    }

    public function statusUpdate(Request $request)
    {
        if (!\Auth::user()->can('update order status')) {
            return response()->json(['error' => __('Permission denied.')], 403);
        }
        if (empty($request->status) || !array_key_exists($request->status, Order::$status)) {
            return response()->json(['error' => __('Invalid order status.')], 422);
        }
        $order = Order::find($request->orderId);
        if (!$order) {
            return response()->json(['error' => __('Order not found.')], 404);
        }
        if (strtolower((string) $order->status) === 'delivered') {
            return response()->json([
                'error' => 'This order has already been marked as Delivered and cannot be updated.'
            ]);
        }

        if (strtolower($request->status) === 'delivered' && empty($order->invoice)) {
            return response()->json([
                'error' => 'This order cannot be marked as Delivered until it is invoiced. Please create the invoice first.'
            ]);
        }

        $order->status = $request->status;
        $order->save();
        $module = 'order_status_update';
        $notification = Notification::where('parent_id', parentId())->where('module', $module)->first();
        $setting = settings();
        $errorMessage = '';

        if (!empty($notification)) {
            $notificationResponse = MessageReplace($notification, $order->id);

            if ($notification->enabled_email == 1 && !empty($order->customers->email)) {
                $data['subject'] = $notificationResponse['subject'];
                $data['message'] = $notificationResponse['message'];
                $data['module'] = $module;
                $data['logo'] = $setting['company_logo'];
                $to = $order->customers->email;
                $response = commonEmailSend($to, $data);
                if ($response['status'] == 'error') {
                    $errorMessage = $response['message'];
                }
            }

            if ($notification->enabled_sms == 1 && !empty($notification->sms_message) && !empty($order->customers->phone_number)) {
                $twilio_sid = getSettingsValByName('twilio_sid');
                if (!empty($twilio_sid)) {
                    send_twilio_msg($order->customers->phone_number, $notificationResponse['sms_message']);
                }
            }
        }
        return response()->json(['success' => true]);
    }

    // Step 1: Customer & Basic Details
    public function createStep1()
    {
        return redirect()->route('order.create');
    }

    public function storeStep1(Request $request)
    {
        // The legacy 3-step wizard collected no customer/cloth type/staff ids; use the real order form.
        return redirect()->route('order.create')->with('error', __('Please create the order using the order form.'));
    }

    // Step 2: Fabric & Customizations
    public function createStep2()
    {
        return redirect()->route('order.create');
    }

    public function storeStep2(Request $request)
    {
        return redirect()->route('order.create')->with('error', __('Please create the order using the order form.'));
    }

    // Step 3: Detailed Measurements & Order Finalization
    public function createStep3()
    {
        return redirect()->route('order.create');
    }

    public function storeStep3(Request $request)
    {
        // Previously this created an order for the logged-in user with a hardcoded cloth type,
        // stage and fabric. Orders must be created through order.store with real values.
        session()->forget(['order_step1', 'order_step2']);
        return redirect()->route('order.create')->with('error', __('Please create the order using the order form.'));
    }

    public function jobCard($ids)
    {
        if (\Auth::user()->can('show order')) {
            $id = Crypt::decrypt($ids);
            $order = Order::with(['customers', 'users', 'clothTypes', 'productionStage'])->find($id);
            if (!$order) {
                return redirect()->back()->with('error', __('Order not found.'));
            }
            $settings = settings();
            return view('order.job_card', compact('order', 'settings'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }
}
