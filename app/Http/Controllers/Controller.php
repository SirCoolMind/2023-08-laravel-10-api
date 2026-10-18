<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Carbon;
use Throwable;

class Controller extends BaseController
{
    use AuthorizesRequests;
    use ValidatesRequests;

    /**
     * Upper bound for "rows_per_page" so a client cannot ask for the whole table at once.
     */
    protected const MAX_PER_PAGE = 500;

    /**
     * Resolve the page size from the "rows_per_page" query input.
     * Zero or negative values (e.g. Vuetify's "All" option = -1) fall back to the maximum.
     */
    protected function perPage(int $default = 15): int
    {
        $perPage = (int) request()->input('rows_per_page', $default);

        if ($perPage <= 0) {
            return static::MAX_PER_PAGE;
        }

        return min($perPage, static::MAX_PER_PAGE);
    }

    /**
     * Resolve the sort direction from the request, accepting the different
     * shapes the frontend sends (order_by=desc, descending=true, sort_by[0][order]=desc).
     */
    protected function sortDirection(): string
    {
        $order = request()->input('sort_by.0.order')
            ?? request()->input('order_by')
            ?? (request()->boolean('descending') ? 'desc' : 'asc');

        return strtolower((string) $order) === 'desc' ? 'desc' : 'asc';
    }

    /**
     * The requested sort column, from sort_by[0][key] (VDataTableServer) or a plain sort_by=key.
     */
    protected function sortKey(): ?string
    {
        $key = request()->input('sort_by.0.key') ?? request()->input('sort_by');

        return is_string($key) ? $key : null;
    }

    /**
     * Parse a date filter in the app timezone. The SPA may send "2026-10-01" or an ISO string
     * such as "2026-09-30T16:00:00Z" (midnight 1 Oct in Kuala Lumpur), which must not become 30 Sep.
     */
    protected function localDate(?string $value): ?Carbon
    {
        return blank($value) ? null : Carbon::parse($value)->setTimezone(config('app.timezone'));
    }

    protected function validationFailed(Validator $validator, ?string $message = null): JsonResponse
    {
        return response()->json([
            'message' => $message ?? __('Error saving record.'),
            'errors'  => $validator->errors(),
        ], 422);
    }

    protected function notFound(?string $message = null): JsonResponse
    {
        return response()->json(['message' => $message ?? __('Record not found.')], 404);
    }

    /**
     * Log the exception and return a 500 response.
     * The exception message is only exposed while APP_DEBUG is on.
     */
    protected function serverError(Throwable $exception, ?string $message = null): JsonResponse
    {
        report($exception);

        $message ??= __('Error saving record.');

        return response()->json([
            'message' => $message,
            'errors'  => config('app.debug') ? $exception->getMessage() : $message,
        ], 500);
    }
}
