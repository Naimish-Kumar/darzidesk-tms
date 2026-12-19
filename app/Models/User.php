<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Lab404\Impersonate\Models\Impersonate;
use Spatie\Permission\Traits\HasRoles;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;
    use HasRoles;
    use Notifiable;
    use Impersonate;
    use \App\Traits\HasMedia;


    protected $fillable = [
        'name',
        'email',
        'google_id',
        'avatar',
        'email_verified_at',
        'email_verification_token',
        'password',
        'type',
        'phone_number',
        'profile',
        'lang',
        'subscription',
        'subscription_expire_date',
        'parent_id',
        'is_active',
        'twofa_secret',
        'code',
        'shop_name',
        'address',
        'city',
        'shop_logo',
        'shop_banner',
        'whatsapp_number',
        'business_hours',
    ];


    protected $hidden = [
        'password',
        'remember_token',
        'twofa_secret',
        'email_verification_token',
        'fcm_token',
    ];


    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    /** First Spatie role name (custom shop roles included), or null. Used by the mobile app to build its menu. */
    public function apiRoleName()
    {
        try {
            return optional($this->roles()->orderBy('id')->first())->name;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Flat list of every permission name the user has (direct + via roles). */
    public function apiPermissionNames()
    {
        try {
            return $this->getAllPermissions()->pluck('name')->unique()->values()->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** ['role' => ..., 'permissions' => [...]] merged into the API's user payloads. */
    public function apiAccessPayload()
    {
        return [
            'role' => $this->apiRoleName(),
            'permissions' => $this->apiPermissionNames(),
            'is_worker' => $this->isWorker(),
        ];
    }

    /** User types whose main job is production work (tailors / karigars). */
    public const WORKER_TYPES = ['employee', 'worker', 'tailor'];

    /**
     * True when the mobile app should open worker (tailor) mode for this user:
     * a shop staff account (not owner, super admin, manager or customer) that is either of a
     * production type (employee / worker / tailor) or cannot manage orders. Those are exactly the
     * users the production endpoints already limit to their own assigned tasks.
     */
    public function isWorker(): bool
    {
        if (in_array($this->type, ['owner', 'super admin', 'manager', 'customer'], true)) {
            return false;
        }
        if (in_array($this->type, self::WORKER_TYPES, true)) {
            return true;
        }
        try {
            return !$this->can('manage order');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * The shop owner whose plan applies to this user (owners: themselves; staff: their parent).
     * Mirrors parentId() without depending on the authenticated user.
     */
    public function subscriptionOwner()
    {
        if (in_array($this->type, ['owner', 'super admin'], true)) {
            return $this;
        }

        return $this->parent_id ? static::find($this->parent_id) : null;
    }

    /** True when the shop's plan has an expiry date that is already in the past. */
    public function hasExpiredSubscription()
    {
        if (in_array($this->type, ['super admin', 'customer'], true)) {
            return false;
        }

        $owner = $this->subscriptionOwner();
        if (!$owner || $owner->type === 'super admin' || empty($owner->subscription_expire_date)) {
            return false;
        }

        try {
            return Carbon::parse($owner->subscription_expire_date)->endOfDay()->isPast();
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function canImpersonate()
    {
        // Example: Only admins can impersonate others
        return $this->type == 'super admin';
    }

    public function totalUser()
    {
        return User::whereNotIn('type', ['customer', 'employee'])->where('parent_id', $this->id)->count();
    }
    public function totalCustomer()
    {
        return User::whereIn('type',['customer'])->where('parent_id', $this->id)->count();
    }
    public function totalEmployee()
    {
        return User::whereIn('type',['employee'])->where('parent_id', $this->id)->count();
    }
    public function totalClothType()
    {
        return ClothType::where('parent_id', $this->id)->count();
    }
    public function totalContact()
    {
        return Contact::where('parent_id', '=', parentId())->count();
    }

    public function roleWiseUserCount($role)
    {
        return User::where('type', $role)->where('parent_id', parentId())->count();
    }

    public static function getDevice($user)
    {
        $mobileType = '/(?:phone|windows\s+phone|ipod|blackberry|(?:android|bb\d+|meego|silk|googlebot) .+? mobile|palm|windows\s+ce|opera mini|avantgo|mobilesafari|docomo)/i';
        $tabletType = '/(?:ipad|playbook|(?:android|bb\d+|meego|silk)(?! .+? mobile))/i';
        if (preg_match_all($mobileType, $user)) {
            return 'mobile';
        } else {
            if (preg_match_all($tabletType, $user)) {
                return 'tablet';
            } else {
                return 'desktop';
            }
        }
    }

    public function subscriptions()
    {
        return $this->hasOne('App\Models\Subscription', 'id', 'subscription');
    }

    public function customers()
    {
        return $this->hasOne('App\Models\Customer','user_id','id');
    }

    public static $systemModules = [
        'user',
        'customer',
        'measurement',
        'order',
        'invoice',
        'expense',
        'contact',
        'note',
        'cloth type',
        'notification',
        'measurement unit',
        'tax',
        'logged history',
        'settings',
        'profit loss',
        'income',
        
    ];

    public function SubscriptionLeftDay()
    {
        $Subscription = Subscription::find($this->subscription);
        if ($Subscription && $Subscription->interval == 'Unlimited') {
            $return = '<span class="text-success">'.__('Unlimited Days Left').'</span>';
        } else {
            $date1 = date_create(date('Y-m-d'));
            $date2 = date_create($this->subscription_expire_date);
            $diff = date_diff($date1, $date2);
            $days = $diff->format("%R%a");
            if($days > 0) {
                $return = '<span class="text-success">'.$days.__(' Days Left').'</span>';
            } else {
                $return = '<span class="text-danger">'.$days.__(' Days Left').'</span>';
            }
        }


        return $return;
    }
}
