<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class DuplicateOpportunity extends RuntimeException
{
    public function __construct(public readonly int $opportunityId)
    {
        parent::__construct('Ja existe uma oportunidade aberta para esta empresa e produto.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => 'duplicate_open_opportunity',
            'opportunity_id' => $this->opportunityId,
        ], 409);
    }
}
