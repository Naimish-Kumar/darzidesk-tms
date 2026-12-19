<?php

namespace App\Http\Controllers\Api\Concerns;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;

/**
 * Opt-in pagination for API list endpoints.
 *
 * Contract: when the request carries a `page` query param the list is paginated
 * (`per_page` default 20, max 100) and the response gains a top-level
 * `meta` object {current_page, last_page, per_page, total}. Without `page` the
 * full list is returned exactly as before, with no `meta` key.
 */
trait PaginatesResponses
{
    protected function wantsPagination(): bool
    {
        return request()->query->has('page');
    }

    protected function perPage(): int
    {
        $perPage = (int) request()->query('per_page', 20);

        return max(1, min(100, $perPage ?: 20));
    }

    protected function currentPage(): int
    {
        return max(1, (int) request()->query('page', 1));
    }

    /**
     * Run a query builder (Eloquent or query builder). Returns [Collection $rows, ?array $meta].
     * $meta is null when the request did not ask for pagination.
     */
    protected function fetchList($query): array
    {
        if (!$this->wantsPagination()) {
            return [$query->get(), null];
        }

        $paginator = $query->paginate($this->perPage(), ['*'], 'page', $this->currentPage());

        return [collect($paginator->items()), $this->paginationMeta($paginator)];
    }

    /** Paginate a list that was already built in memory. Returns [Collection $rows, ?array $meta]. */
    protected function paginateCollection(Collection $items): array
    {
        if (!$this->wantsPagination()) {
            return [$items->values(), null];
        }

        $perPage = $this->perPage();
        $page = $this->currentPage();
        $paginator = new Paginator(
            $items->forPage($page, $perPage)->values(),
            $items->count(),
            $perPage,
            $page
        );

        return [collect($paginator->items())->values(), $this->paginationMeta($paginator)];
    }

    protected function paginationMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }

    /**
     * Standard list envelope: {success: true, <key>: rows, ...extra, meta?}.
     * When $key is not "data" the rows are also returned under "data".
     */
    protected function listResponse($rows, ?array $meta, string $key = 'data', array $extra = []): JsonResponse
    {
        $rows = $rows instanceof Collection ? $rows->values() : $rows;
        $payload = ['success' => true, $key => $rows];
        if ($key !== 'data') {
            $payload['data'] = $rows;
        }
        $payload = array_merge($payload, $extra);
        if ($meta !== null) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload);
    }

    /** Numeric money value with 2 decimals, for the `<key>_value` siblings of formatted strings. */
    protected function moneyValue($amount): float
    {
        return round((float) $amount, 2);
    }

    protected function currencySymbol(): string
    {
        return settings()['CURRENCY_SYMBOL'] ?? '₹';
    }

    /** LIKE pattern for user search input. */
    protected function likeTerm(string $search): string
    {
        return '%' . trim($search) . '%';
    }
}
