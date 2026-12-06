<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Pipeline;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;

class PipelineController extends ApiController
{
    public function index(): JsonResponse
    {
        $this->authorizeAbility(Permissions::CRM_VIEW);

        return response()->json(Pipeline::query()->with('stages')->orderByDesc('is_default')->orderBy('id')->get());
    }
}
