<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MallMap;
use App\Services\FloorEditor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The 3D editor's floor details: change a floor's code, name and height
 * after import (FloorEditor). Only a signed-in administrator can.
 */
class MapFloorController extends Controller
{
    public function __construct(private FloorEditor $floors) {}

    public function update(Request $request, MallMap $mallMap, string $floorCode): JsonResponse
    {
        abort_unless(in_array($floorCode, $mallMap->floor_codes, true), 404);

        $data = $request->validate([
            'floor_code' => ['required', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:'.FloorEditor::MAX_NAME],
            'elevation_m' => ['required', 'numeric', 'between:'.FloorEditor::MIN_ELEVATION.','.FloorEditor::MAX_ELEVATION],
        ], [
            'floor_code.required' => 'Give the floor a code, such as G or F1.',
            'name.required' => 'Give the floor a name.',
            'elevation_m.required' => 'Give the height of the floor in metres.',
            'elevation_m.numeric' => 'The floor height is a number of metres.',
        ]);

        try {
            $floor = $this->floors->update($mallMap, $floorCode, $data);
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['floor' => $error->getMessage()]);
        }

        $message = "Saved floor {$floor['floor_code']} · {$floor['name']} ({$floor['elevation_m']} m).";
        if ($floor['floor_code'] !== $floorCode) {
            $message .= ' Facilities placed on it show as moved in the Smart Mall app until the app’s floor codes match this map’s again.';
        }

        return response()->json([
            'floor' => ['floor_code' => $floor['floor_code'], 'name' => $floor['name'], 'elevation_m' => $floor['elevation_m']],
            'floor_codes' => $mallMap->refresh()->floor_codes,
            'message' => $message,
        ]);
    }
}
