<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    use HasFactory;


    protected $fillable = [
        'user_id',
        'type',
        'module',
        'name',
        'subject',
        'message',
        'is_read',
        'short_code',
        'enabled_email',
        'enabled_sms',
        'parent_id',
    ];

    protected $casts = [
        'short_code' => 'array',
    ];

    /**
     * The notifications table holds two kinds of rows:
     *  - email/SMS templates: user_id 0/null, parent_id = shop owner, module in the template list
     *    (user_create, order_create, ...), usually with short_code set;
     *  - in-app notifications: user_id = recipient (or 0/null for a shop-wide broadcast).
     */
    public static function templateModules(): array
    {
        $modules = array_keys(self::$modules);
        if (function_exists('defaultTemplateList')) {
            $modules = array_merge($modules, array_column(defaultTemplateList(), 'module'));
        }

        return array_values(array_unique($modules));
    }

    /** Email/SMS templates of one shop. */
    public function scopeTemplatesOf($query, $shopId)
    {
        return $query->where('parent_id', $shopId)
            ->where(function ($q) {
                $q->whereNull('user_id')->orWhere('user_id', 0);
            })
            ->whereIn('module', self::templateModules());
    }

    /** In-app inbox of a user: rows addressed to them plus their shop's broadcasts (never templates). */
    public function scopeInboxOf($query, $user, $shopId)
    {
        return $query->where(function ($q) use ($user, $shopId) {
            $q->where('user_id', $user->id)
                ->orWhere(function ($sub) use ($shopId) {
                    $sub->where('parent_id', $shopId)
                        ->where(function ($q2) {
                            $q2->whereNull('user_id')->orWhere('user_id', 0);
                        })
                        ->whereNull('short_code')
                        ->where(function ($q3) {
                            $q3->whereNull('module')->orWhereNotIn('module', self::templateModules());
                        });
                });
        });
    }


    static $modules = [
        'user_create' =>
        [
            'module' => 'user_create',
            'name' => 'New User',
            'short_code' => ['{company_name}', '{company_email}', '{company_phone_number}', '{company_address}', '{company_currency}', '{new_user_name}', '{app_link}', '{username}', '{password}'],
            'subject' => 'Welcome to {company_name}!',
            'templete' => '
                <p><strong>Dear {new_user_name}</strong>,</p><p>&nbsp;</p><blockquote><p>Welcome to {company_name}! We are excited to have you on board and look forward to providing you with an exceptional experience.</p><p>We hope you enjoy your experience with us. If you have any feedback, feel free to share it with us.</p><p>&nbsp;</p><p>Your account details are as follows:</p><p><strong>App Link:</strong> <a href="{app_link}">{app_link}</a></p><p><strong>Username:</strong> {username}</p><p><strong>Password:</strong> {password}</p><p>&nbsp;</p><p>Thank you for choosing {company_name}!</p></blockquote><p>Best regards,</p><p>{company_name}</p><p>{company_email}</p>
            ',
        ] 
    ];
}
