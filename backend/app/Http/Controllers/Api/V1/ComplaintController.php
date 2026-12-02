<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ComplaintCategory;
use App\Enums\ComplaintStatus;
use App\Enums\TripStatus;
use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Models\Trip;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * US-603 §4.2 — dispute filing. Photos go to the private disk under
 * disputes/{trip_id}/ and the admin complaint queue (US-703) is notified.
 */
class ComplaintController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): JsonResponse
    {
        $complaints = Complaint::where('complainant_id', $request->user()->id)->latest()->limit(50)->get();

        return response()->json(['complaints' => $complaints->map(fn (Complaint $c) => $this->present($c))]);
    }

    public function store(Request $request, Trip $trip): JsonResponse
    {
        $this->authorize('view', $trip);
        $user = $request->user();

        if (in_array($trip->status, [TripStatus::Cancelled], true)) {
            return response()->json(['message' => 'Impossible de signaler un trajet annulé.'], 422);
        }

        $validated = $request->validate([
            'category' => ['required', Rule::enum(ComplaintCategory::class)],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['image', 'max:5120'],
        ]);

        $alreadyOpen = Complaint::where('trip_id', $trip->id)
            ->where('complainant_id', $user->id)
            ->whereIn('status', [ComplaintStatus::Open, ComplaintStatus::UnderInvestigation])
            ->exists();
        if ($alreadyOpen) {
            return response()->json(['message' => 'Un litige est déjà en cours pour ce trajet.'], 422);
        }

        $paths = collect($request->file('photos', []))->map(fn ($file) => $file->storeAs(
            "disputes/{$trip->id}", Str::uuid().'.'.$file->extension(), 'private'
        ))->values()->all();

        $complaint = Complaint::create([
            'trip_id' => $trip->id,
            'complainant_id' => $user->id,
            'against_id' => $user->id === $trip->client_user_id ? $trip->driver_user_id : $trip->client_user_id,
            'category' => $validated['category'],
            'description' => $validated['description'],
            'photo_paths' => $paths,
            'status' => ComplaintStatus::Open,
        ]);

        $admins = User::all()->filter->isAdmin();
        if ($admins->isNotEmpty()) {
            Notification::make()
                ->title("Nouveau litige #{$complaint->id} (trajet #{$trip->id})")
                ->body(Str::limit($complaint->description, 120))
                ->warning()
                ->sendToDatabase($admins);
        }

        return response()->json(['message' => 'Votre signalement a été transmis à notre équipe.', 'complaint' => $this->present($complaint)], 201);
    }

    /** Photo streaming for the complainant and admins. */
    public function photo(Request $request, Complaint $complaint, int $index)
    {
        $user = $request->user();
        abort_unless($user->id === $complaint->complainant_id || $user->isAdmin(), 403);
        $path = $complaint->photo_paths[$index] ?? null;
        abort_unless($path && Storage::disk('private')->exists($path), 404);

        return Storage::disk('private')->response($path);
    }

    private function present(Complaint $c): array
    {
        return [
            'id' => $c->id,
            'trip_id' => $c->trip_id,
            'category' => $c->category->value,
            'description' => $c->description,
            'status' => $c->status->value,
            'photos_count' => count($c->photo_paths ?? []),
            'created_at' => $c->created_at?->toIso8601String(),
        ];
    }
}
