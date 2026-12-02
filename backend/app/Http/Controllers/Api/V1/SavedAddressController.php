<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SavedAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** US-304 — address book (max 20 per user, owner-scoped). */
class SavedAddressController extends Controller
{
    public const MAX = 20;

    private function rules(bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return [
            'label' => [$req, 'string', 'max:50'],
            'address' => [$req, 'string', 'max:500'],
            'latitude' => [$req, 'numeric', 'between:-90,90'],
            'longitude' => [$req, 'numeric', 'between:-180,180'],
        ];
    }

    private function present(SavedAddress $a): array
    {
        return [
            'id' => $a->id,
            'label' => $a->label,
            'address' => $a->address,
            'latitude' => (float) $a->latitude,
            'longitude' => (float) $a->longitude,
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $items = SavedAddress::where('user_id', $request->user()->id)->orderBy('label')->get();

        return response()->json(['addresses' => $items->map(fn ($a) => $this->present($a))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules());
        if (SavedAddress::where('user_id', $request->user()->id)->count() >= self::MAX) {
            return response()->json(['message' => 'Vous avez atteint la limite de '.self::MAX.' adresses.'], 422);
        }

        $address = SavedAddress::create($data + ['user_id' => $request->user()->id]);

        return response()->json(['address' => $this->present($address)], 201);
    }

    public function update(Request $request, SavedAddress $savedAddress): JsonResponse
    {
        abort_unless($savedAddress->user_id === $request->user()->id, 404);
        $savedAddress->update($request->validate($this->rules(true)));

        return response()->json(['address' => $this->present($savedAddress)]);
    }

    public function destroy(Request $request, SavedAddress $savedAddress): JsonResponse
    {
        abort_unless($savedAddress->user_id === $request->user()->id, 404);
        $savedAddress->delete();

        return response()->json(null, 204);
    }
}
