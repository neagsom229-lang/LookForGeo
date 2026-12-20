<?php

namespace App\Http\Controllers;

use App\Services\OpenStreetMapService;
use Illuminate\Http\Request;

class LandmarkController extends Controller
{
    public function __construct(
        protected OpenStreetMapService $osmService
    ) {}

    /**
     * Retired legacy synchronous landmark identification endpoint.
     *
     * POST /api/identify used a separate legacy AI pipeline and could return
     * fabricated geography on provider failures. Authenticated callers get an
     * explicit 410; POST /api/analyze is the supported replacement.
     */
    public function identify(Request $request)
    {
        return response()->json([
            'success' => false,
            'error' => 'endpoint_retired',
            'message' => 'POST /api/identify has been retired. Use POST /api/analyze for geolocation analysis.',
        ], 410);
    }

    /**
     * Search for a place manually.
     */
    public function searchPlace(Request $request)
    {
        $request->validate([
            'query' => 'required|string|min:2',
            'category' => 'sometimes|string',
        ]);

        $results = $this->osmService->searchPlaces(
            $request->input('query'),
            $request->input('category', '')
        );

        return response()->json([
            'success' => true,
            'results' => $results,
        ]);
    }
}
