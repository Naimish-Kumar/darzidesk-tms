<?php

namespace App\Services;

use App\Http\Middleware\EnsureApiPermission;
use App\Models\Measurement;
use App\Models\Media;
use App\Models\Order;
use App\Models\ProductionAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Who may see, add and remove photos of orders, measurements and customers.
 *
 *  - view:   manage/show permission of the item type (orders: also a worker assigned to it)
 *  - upload: create/edit permission of the item type (orders: an assigned worker may add
 *            "finished" and "fitting" photos)
 *  - delete: edit permission of the item type, or the user who uploaded the photo
 *
 * Owners and super admins pass every check (EnsureApiPermission::allows). Customers never do.
 */
class MediaAccess
{
    public const TYPES = ['order', 'measurement', 'customer'];

    /** Kinds an assigned worker may upload to an order. */
    public const WORKER_KINDS = ['finished', 'fitting'];

    private const VIEW = [
        'order' => ['manage order', 'show order'],
        'measurement' => ['manage measurement', 'show measurement'],
        'customer' => ['manage customer', 'show customer'],
    ];

    private const UPLOAD = [
        'order' => ['edit order', 'create order'],
        'measurement' => ['edit measurement', 'create measurement'],
        'customer' => ['edit customer', 'create customer'],
    ];

    private const EDIT = [
        'order' => ['edit order'],
        'measurement' => ['edit measurement'],
        'customer' => ['edit customer'],
    ];

    public const DEFAULT_KIND = [
        'order' => 'reference',
        'measurement' => 'measurement',
        'customer' => 'customer',
    ];

    /** The item of the given type inside the shop, or null. */
    public static function resolve(string $type, $id, int $parentId): ?Model
    {
        if (!is_numeric($id)) {
            return null;
        }
        switch ($type) {
            case 'order':
                return Order::withoutGlobalScopes()->where('parent_id', $parentId)->find($id);
            case 'measurement':
                return Measurement::withoutGlobalScopes()->where('parent_id', $parentId)->find($id);
            case 'customer':
                return User::where('parent_id', $parentId)->where('type', 'customer')->find($id);
        }

        return null;
    }

    /** The item a media record belongs to (shop-checked), or null. */
    public static function attachableOf(Media $media): ?Model
    {
        return self::resolve($media->typeName(), $media->attachable_id, (int) $media->parent_id);
    }

    public static function isAssignedWorker(User $user, Model $item): bool
    {
        return $item instanceof Order
            && ProductionAssignment::withoutGlobalScopes()
                ->where('parent_id', $item->parent_id)
                ->where('order_id', $item->id)
                ->where('worker_id', $user->id)
                ->exists();
    }

    public static function canView(User $user, string $type, Model $item): bool
    {
        if ($user->type === 'customer') {
            return false;
        }

        return EnsureApiPermission::allows($user, self::VIEW[$type] ?? [])
            || self::isAssignedWorker($user, $item);
    }

    public static function canUpload(User $user, string $type, Model $item, string $kind): bool
    {
        if ($user->type === 'customer') {
            return false;
        }
        if (EnsureApiPermission::allows($user, self::UPLOAD[$type] ?? [])) {
            return true;
        }

        return in_array($kind, self::WORKER_KINDS, true) && self::isAssignedWorker($user, $item);
    }

    public static function canDelete(User $user, Media $media): bool
    {
        if ($user->type === 'customer') {
            return false;
        }

        return EnsureApiPermission::allows($user, self::EDIT[$media->typeName()] ?? [])
            || ((int) $media->uploaded_by === (int) $user->id);
    }

    public static function countFor(Model $item): int
    {
        return Media::where('attachable_type', $item->getMorphClass())
            ->where('attachable_id', $item->getKey())
            ->count();
    }
}
