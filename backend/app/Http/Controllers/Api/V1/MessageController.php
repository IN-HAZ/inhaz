<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TripStatus;
use App\Events\MessageSent;
use App\Http\Controllers\Controller;
use App\Http\Resources\MessageResource;
use App\Models\Message;
use App\Models\Trip;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * US-503 — in-app trip chat (text + photo), spec 06 §3.
 * Unlocked for both trip participants once the trip exists; read-only
 * after cancellation.
 */
class MessageController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, Trip $trip): JsonResponse
    {
        $this->authorize('view', $trip);

        $validated = $request->validate(['after_id' => ['nullable', 'integer', 'min:0']]);

        $messages = $trip->messages()
            ->with('sender')
            ->when($validated['after_id'] ?? null, fn ($q, $after) => $q->where('id', '>', $after))
            ->orderBy('id')
            ->limit(200)
            ->get();

        // Opening the thread marks the other party's messages as read.
        $trip->messages()
            ->where('sender_id', '!=', $request->user()->id)
            ->whereNull('read_at')
            ->get()
            ->each(fn (Message $m) => $m->update(['read_at' => now()]));

        return response()->json(['messages' => MessageResource::collection($messages)]);
    }

    public function store(Request $request, Trip $trip): JsonResponse
    {
        $this->authorize('view', $trip);

        if ($trip->status === TripStatus::Cancelled) {
            return response()->json(['message' => 'La discussion est fermée pour un trajet annulé.'], 422);
        }

        $validated = $request->validate([
            'content' => ['nullable', 'string', 'max:1000', 'required_without:photo'],
            'photo' => ['nullable', 'image', 'max:5120', 'required_without:content'],
        ]);

        if (! empty($validated['content']) && $request->hasFile('photo')) {
            return response()->json(['message' => 'Envoyez soit un texte, soit une photo.'], 422);
        }

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $request->file('photo')->storeAs(
                "chat/{$trip->id}",
                Str::uuid().'.'.$request->file('photo')->extension(),
                'private'
            );
        }

        $message = $trip->messages()->create([
            'delivery_request_id' => $trip->delivery_request_id,
            'sender_id' => $request->user()->id,
            'content' => $validated['content'] ?? null,
            'photo_path' => $photoPath,
        ])->load('sender');

        MessageSent::dispatch($message);

        return response()->json(['message' => new MessageResource($message)], 201);
    }

    public function photo(Request $request, Message $message)
    {
        abort_unless($message->trip && $request->user()->can('view', $message->trip), 403);
        abort_unless($message->photo_path && Storage::disk('private')->exists($message->photo_path), 404);

        return Storage::disk('private')->response($message->photo_path);
    }
}
