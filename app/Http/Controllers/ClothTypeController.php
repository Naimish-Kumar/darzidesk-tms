<?php

namespace App\Http\Controllers;

use App\Models\ClothMeasureType;
use App\Models\ClothType;
use App\Models\MeasurementUnit;
use App\Models\Subscription;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class ClothTypeController extends Controller
{

    public function index()
    {
        if (\Auth::user()->can('manage cloth type')) {
            $clothTypes = ClothType::where('parent_id', parentId())->orderBy('id', 'desc')->get();
            return view('cloth_type.index', compact('clothTypes'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }


    public function create()
    {
        if (\Auth::user()->can('create cloth type')) {
            $gender = ClothType::$gender;
            $unit = MeasurementUnit::where('parent_id', parentId())->get()->pluck('unit', 'id');
            $taxes = Tax::where('parent_id', parentId())->get()->pluck('tax', 'id');
            return view('cloth_type.create', compact('gender', 'unit', 'taxes'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }


    public function store(Request $request)
    {

        if (\Auth::user()->can('create cloth type')) {
            $validator = \Validator::make(
                $request->all(),
                [
                    'title' => 'required',
                    'gender' => 'required',
                    'amount' => 'required',
                ]
            );
            if ($validator->fails()) {
                $messages = $validator->getMessageBag();
                return redirect()->back()->with('error', $messages->first())->withInput();
            }
            $ids = parentId();
            $authUser = User::find($ids);
            $totalClothType = $authUser->totalClothType();
            $subscription = Subscription::find($authUser->subscription);
            // No plan assigned: no limit, same as the API plan.limit middleware.
            if ($subscription && $subscription->cloth_type_limit != 0 && $totalClothType >= $subscription->cloth_type_limit) {
                return redirect()->back()->with('error', __('Your cloth type limit is over, please upgrade your subscription.'));
            }
            $clothType = new ClothType();
            $clothType->title = $request->title;
            $clothType->gender = $request->gender;
            $clothType->amount = $request->amount;
            $clothType->taxes = !empty($request->taxes) ? implode(',', $request->taxes) : null;
            $clothType->note = !empty($request->note) ? $request->note : null;
            if ($request->exists('hsn_sac')) {
                $hsn = preg_replace('/\D/', '', (string) $request->hsn_sac);
                $clothType->hsn_sac = (strlen($hsn) >= 4 && strlen($hsn) <= 8) ? $hsn : null;
            }
            $clothType->parent_id = parentId();
            $clothType->save();

            // Measurement rows are optional: a cloth type can be saved without any.
            if (is_array($request->measurement_title) && is_array($request->measurement_unit) && is_array($request->order)) {
                $measurement_title = $request->measurement_title;
                $measurement_unit = $request->measurement_unit;
                $order = $request->order;

                foreach ($measurement_title as $key => $title) {
                    $clothMeasureType = new ClothMeasureType();
                    $clothMeasureType->cloth_type_id = $clothType->id;
                    $clothMeasureType->title = $title;
                    $clothMeasureType->unit = $measurement_unit[$key] ?? null;
                    $clothMeasureType->order = $order[$key] ?? $key;
                    $clothMeasureType->save();
                }
            }


            return redirect()->route('cloth-type.index')->with('success', __('Cloth Type successfully created.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }


    public function show($ids)
    {
        if (\Auth::user()->can('show cloth type')) {
            $id = Crypt::decrypt($ids);
            $clothType = ClothType::find($id);
            return view('cloth_type.show', compact('clothType'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }


    public function edit($ids)
    {
        if (\Auth::user()->can('edit cloth type')) {
            $id = Crypt::decrypt($ids);
            $clothType = ClothType::find($id);
            $gender = ClothType::$gender;
            $unit = MeasurementUnit::where('parent_id', parentId())->get()->pluck('unit', 'id');
            $taxes = Tax::where('parent_id', parentId())->get()->pluck('tax', 'id');
            return view('cloth_type.edit', compact('clothType', 'gender', 'unit', 'taxes'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }


    public function update(Request $request, $id)
    {
        if (\Auth::user()->can('edit cloth type')) {
            $validator = \Validator::make(
                $request->all(),
                [
                    'title' => 'required',
                    'gender' => 'required',
                    'amount' => 'required',
                ]
            );
            $id = decrypt($id);
            $clothType = ClothType::find($id);
            if ($validator->fails()) {
                $messages = $validator->getMessageBag();
                return redirect()->back()->with('error', $messages->first());
            }
            $clothType = ClothType::find($id);
            $clothType->title = $request->title;
            $clothType->gender = $request->gender;
            $clothType->amount = $request->amount;
            $clothType->taxes = !empty($request->taxes) ? implode(',', $request->taxes) : null;
            $clothType->note = !empty($request->note) ? $request->note : null;
            if ($request->exists('hsn_sac')) {
                $hsn = preg_replace('/\D/', '', (string) $request->hsn_sac);
                $clothType->hsn_sac = (strlen($hsn) >= 4 && strlen($hsn) <= 8) ? $hsn : null;
            }
            $clothType->save();

            // Measurement rows are optional: a cloth type can be saved without any.
            if (is_array($request->measurement_title) && is_array($request->measurement_unit) && is_array($request->order)) {
                $id = $request->id;
                $measurement_title = $request->measurement_title;
                $measurement_unit = $request->measurement_unit;
                $order = $request->order;

                foreach ($measurement_title as $key => $title) {
                    $clothMeasureType = null;
                    if (isset($id[$key]) && !empty($id[$key])) {
                        // Only rows of this cloth type: an id from another shop is treated as a new row.
                        $clothMeasureType = ClothMeasureType::where('cloth_type_id', $clothType->id)->find($id[$key]);
                    }
                    if (empty($clothMeasureType)) {
                        $clothMeasureType = new ClothMeasureType();
                        $clothMeasureType->cloth_type_id = $clothType->id;
                    }
                    $clothMeasureType->title = $title;
                    $clothMeasureType->unit = $measurement_unit[$key] ?? null;
                    $clothMeasureType->order = $order[$key] ?? $key;
                    $clothMeasureType->save();
                }
            }

            return redirect()->route('cloth-type.index')->with('success', __('Cloth Type successfully updated.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }


    public function destroy($id)
    {
        if (\Auth::user()->can('delete cloth type')) {
            $id = decrypt($id);
            $clothType = ClothType::find($id);
            ClothMeasureType::where('cloth_type_id', $clothType->id)->delete();
            $clothType->delete();
            return redirect()->back()->with('success', 'Cloth Type successfully deleted.');
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }

    public function clothTypeMeasureDestroy(Request $request)
    {
        if (!empty($request->id)) {
            $measure = ClothMeasureType::find($request->id);
            $measure->delete();
        }
        return 1;
    }
}
