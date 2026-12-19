<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Email/SMS template management. Templates live in the notifications table next to in-app
 * notifications; only the shop owner (or the super admin, for their own templates) may manage
 * them, and only the templates of their own shop (parent_id = parentId()).
 */
class NotificationController extends Controller
{
    private function canManageTemplates(string $permission): bool
    {
        $user = \Auth::user();

        if ($user->type === 'super admin') {
            return true;
        }

        return $user->type === 'owner' && $user->can($permission);
    }

    /** A template of the current shop, or 404. */
    private function findTemplate($encryptedId): Notification
    {
        try {
            $id = decrypt($encryptedId);
        } catch (\Throwable $e) {
            abort(404);
        }

        return Notification::templatesOf(parentId())->where('id', $id)->firstOrFail();
    }

    public function index()
    {
        if ($this->canManageTemplates('manage notification')) {
            $notifications = Notification::templatesOf(parentId())->orderBy('id', 'desc')->get();
            return view('notification.index', compact('notifications'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }

    public function create()
    {
        if (!$this->canManageTemplates('create notification')) {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
        $Notifications = Notification::$modules;
        $notification_option = [];
        foreach ($Notifications as $key => $value) {
            $notification_option[$key] = $value['name'];
        }
        return view('notification.create', compact('notification_option', 'Notifications'));
    }

    public function store(Request $request)
    {
        if ($this->canManageTemplates('create notification')) {
            $validator = \Validator::make(
                $request->all(),
                [
                    'module' => 'required|in:' . implode(',', Notification::templateModules()),
                    'subject' => 'required',
                    'message' => 'required',
                ]
            );
            if ($validator->fails()) {
                $messages = $validator->getMessageBag();
                return redirect()->back()->with('error', $messages->first());
            }

            $exist = Notification::templatesOf(parentId())->where('module', $request->module)->first();
            if (empty($exist)) {
                $notification = new Notification();
                $notification->module = $request->module;
                $notification->parent_id = parentId();
                $notification->subject = $request->subject;
                $notification->message = $request->message;

                $notification->save();

                return redirect()->route('notification.index')->with('success', __('Notification successfully created.'));
            } else {
                return redirect()->back()->with('error', __('Notification already exist'));
            }
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }

    public function show($id)
    {
        //
    }

    public function edit($id)
    {
        if (!$this->canManageTemplates('edit notification')) {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
        $notification = $this->findTemplate($id);
        $short_code = $notification->short_code;


        $Notifications = Notification::$modules;
        $notification_option = [];
        foreach ($Notifications as $key => $value) {
            $notification_option[$key] = $value['name'];
        }
        return view('notification.edit', compact('notification', 'notification_option', 'Notifications'));
    }

    public function update(Request $request, $id)
    {
        if ($this->canManageTemplates('edit notification')) {
            $validator = \Validator::make(
                $request->all(),
                [
                    'subject' => 'required',
                    'message' => 'required',
                ]
            );
            if ($validator->fails()) {
                $messages = $validator->getMessageBag();
                return redirect()->back()->with('error', $messages->first());
            }
            $notification = $this->findTemplate($id);
            $notification->subject = $request->subject;
            $notification->message = $request->message;
            $notification->enabled_email = $request->enabled_email;
            $notification->enabled_sms = $request->enabled_sms;
            $notification->sms_message = $request->sms_message;
            $notification->save();

            return redirect()->route('notification.index')->with('success', __('Notification successfully updated.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }

    public function destroy($id)
    {
        if ($this->canManageTemplates('delete notification')) {
            $notification = $this->findTemplate($id);
            $notification->delete();
            return redirect()->back()->with('success', __('Notification successfully deleted.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }
}
