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

    protected const MAX_PER_PAGE = 500;

    protected function perPage(int $default = 15): int
    {
        $perPage = (int) request()->input('rows_per_page', $default);

        if ($perPage <= 0) {
            return static::MAX_PER_PAGE;
        }

        return min($perPage, static::MAX_PER_PAGE);
    }

    protected function sortDirection(): string
    {
        $order = request()->input('sort_by.0.order')
            ?? request()->input('order_by')
            ?? (request()->boolean('descending') ? 'desc' : 'asc');

        return strtolower((string) $order) === 'desc' ? 'desc' : 'asc';
    }

    protected function sortKey(): ?string
    {
        $key = request()->input('sort_by.0.key') ?? request()->input('sort_by');

        return is_string($key) ? $key : null;
    }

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
