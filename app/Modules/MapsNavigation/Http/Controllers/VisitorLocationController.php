<?php

namespace App\Modules\MapsNavigation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MapsNavigation\Exceptions\VisitorLocationRefused;
use App\Modules\MapsNavigation\Http\Requests\SetVisitorLocationRequest;
use App\Modules\MapsNavigation\Services\VisitorLocationService;
use Illuminate\Http\JsonResponse;

/**
 * Set My Location (ISM-205): the visitor's place in one mall, set from a
 * scanned QR code and kept in their session. A refused scan answers with
 * the reason and the place the visitor still has.
 */
class VisitorLocationController extends Controller
{
    public function __construct(private VisitorLocationService $locations) {}

    public function show(Mall $publicMall): JsonResponse
    {
        return response()->json(['data' => $this->locations->present($publicMall, $this->locations->current($publicMall))]);
    }

    public function store(SetVisitorLocationRequest $request, Mall $publicMall): JsonResponse
    {
        try {
            $location = $this->locations->setFromScan($publicMall, $request->validated('code'));
        } catch (VisitorLocationRefused $refused) {
            return response()->json([
                'message' => $refused->getMessage(),
                'reason' => $refused->reason,
                'data' => $this->locations->present($publicMall, $this->locations->current($publicMall)),
            ], $refused->status);
        }

        return response()->json([
            'message' => __('Your location is set to :place.', ['place' => $location['label']]),
            'data' => $this->locations->present($publicMall, $location),
        ]);
    }

    public function destroy(Mall $publicMall): JsonResponse
    {
        $this->locations->clear($publicMall);

        return response()->json(['message' => __('Your location is cleared.'), 'data' => null]);
    }
}
