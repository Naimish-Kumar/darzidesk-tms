<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Allocates shop-scoped running numbers (orders.order_id, invoices.invoice_id) without collisions.
 *
 * The number is allocated and the record created inside one DB transaction that first locks the
 * shop owner's users row (SELECT ... FOR UPDATE), so two concurrent creators for the same shop are
 * serialised on MySQL. SQLite ignores the lock but serialises writers anyway. If a unique-index
 * violation still happens (e.g. a number written by another path), the whole allocation is retried once.
 */
class DocumentNumber
{
    public const ORDER = 'order';
    public const INVOICE = 'invoice';

    /** @var array<string, array{0: class-string<Model>, 1: string}> */
    private const TYPES = [
        self::ORDER => [Order::class, 'order_id'],
        self::INVOICE => [Invoice::class, 'invoice_id'],
    ];

    /** Allocations made in this process: [[type, shopId, number], ...] (for diagnostics and tests). */
    private static array $allocations = [];

    /**
     * Allocate the next order number for $shopId and run $create($number) in the same transaction.
     * $create must persist the order (and anything else that belongs with it) and return its result.
     */
    public static function createOrder(int $shopId, callable $create, $preferred = null, int $start = 1)
    {
        return static::create(self::ORDER, $shopId, $create, $preferred, $start);
    }

    /** Same as createOrder() for invoices. */
    public static function createInvoice(int $shopId, callable $create, $preferred = null, int $start = 1)
    {
        return static::create(self::INVOICE, $shopId, $create, $preferred, $start);
    }

    /**
     * @param  string  $type  self::ORDER or self::INVOICE
     * @param  mixed  $preferred  a number the user typed / the form showed; used only when free
     * @param  int  $start  number to use for the shop's first document
     */
    public static function create(string $type, int $shopId, callable $create, $preferred = null, int $start = 1)
    {
        $attempts = 0;

        while (true) {
            $attempts++;
            try {
                return DB::transaction(function () use ($type, $shopId, $create, $preferred, $start) {
                    static::lockShop($shopId);
                    $number = static::pick($type, $shopId, $preferred, $start);
                    $result = $create($number);
                    static::$allocations[] = [$type, $shopId, $number];

                    return $result;
                });
            } catch (QueryException $e) {
                if ($attempts >= 2 || !static::isUniqueViolation($e)) {
                    throw $e;
                }
                // Retry once with a fresh number; the preferred number is evidently taken.
                $preferred = null;
            }
        }
    }

    /** Allocations made by this process, newest last. */
    public static function allocations(): array
    {
        return static::$allocations;
    }

    public static function flushAllocations(): void
    {
        static::$allocations = [];
    }

    /** Next free number for the shop (max + 1, or $start for the first document). Call inside a transaction. */
    public static function next(string $type, int $shopId, int $start = 1): int
    {
        [$model, $column] = self::TYPES[$type];
        $max = $model::withoutGlobalScopes()->where('parent_id', $shopId)->max($column);

        return $max === null ? $start : ((int) $max) + 1;
    }

    /** Preview of the next number (for create forms). Not reserved: creation re-allocates. */
    public static function peek(string $type, int $shopId, int $start = 1): int
    {
        return static::next($type, $shopId, $start);
    }

    /** True when $number is already used by another document of the shop. */
    public static function isTaken(string $type, int $shopId, $number, ?int $exceptId = null): bool
    {
        [$model, $column] = self::TYPES[$type];

        return $model::withoutGlobalScopes()
            ->where('parent_id', $shopId)
            ->where($column, (int) $number)
            ->when($exceptId, function ($q) use ($exceptId) {
                $q->where('id', '!=', $exceptId);
            })
            ->exists();
    }

    private static function pick(string $type, int $shopId, $preferred, int $start): int
    {
        if (is_numeric($preferred) && (int) $preferred > 0 && !static::isTaken($type, $shopId, $preferred)) {
            return (int) $preferred;
        }

        return static::next($type, $shopId, $start);
    }

    private static function lockShop(int $shopId): void
    {
        DB::table('users')->where('id', $shopId)->lockForUpdate()->first(['id']);
    }

    public static function isUniqueViolation(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? $e->getCode();
        $driverCode = $e->errorInfo[1] ?? null;

        return $driverCode === 1062 // MySQL duplicate entry
            || $driverCode === 19 && stripos($e->getMessage(), 'UNIQUE') !== false // SQLite constraint
            || $sqlState === '23505' // PostgreSQL
            || ($sqlState === '23000' && stripos($e->getMessage(), 'unique') !== false)
            || ($sqlState === '23000' && stripos($e->getMessage(), 'duplicate') !== false);
    }
}
