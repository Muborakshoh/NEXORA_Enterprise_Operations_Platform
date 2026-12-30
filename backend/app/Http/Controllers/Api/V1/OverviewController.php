<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ParsesFilters;
use App\Http\Controllers\Controller;
use App\Services\OverviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OverviewController extends Controller
{
    use ParsesFilters;

    public function show(Request $request, OverviewService $overview): JsonResponse
    {
        return $this->ok([
            // {} rather than [] when there is nothing to see.
            'modules' => (object) $overview->figures($request->user()),
            'recent_activity' => $overview->recentActivity($request->user()),
        ]);
    }
}
