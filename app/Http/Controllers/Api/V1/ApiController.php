<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

abstract class ApiController extends Controller
{
    protected function authorizeAbility(string $permission): void
    {
        Gate::authorize($permission);
    }

    protected function workspaceId(): int
    {
        return app(CurrentWorkspace::class)->requireId();
    }

    protected function perPage(Request $request): int
    {
        return max(1, min((int) $request->query('per_page', 25), 100));
    }

    /** Resposta paginada no formato {data, links, meta}. */
    protected function page(LengthAwarePaginator $paginator): AnonymousResourceCollection
    {
        return JsonResource::collection($paginator);
    }

    protected function idempotencyKey(Request $request): ?string
    {
        $key = $request->header('Idempotency-Key');

        return is_string($key) && $key !== '' ? substr($key, 0, 120) : null;
    }
}
