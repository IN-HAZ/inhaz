<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RequestPhotoResource;
use App\Models\DeliveryRequest;
use App\Models\RequestPhoto;
use App\Services\RequestPhotoService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class RequestPhotoController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private RequestPhotoService $requestPhotoService) {}

    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'heic'];

    private const MAX_PHOTOS_PER_REQUEST = 10;

    public function presignedUrls(Request $request, DeliveryRequest $deliveryRequest): JsonResponse
    {
        $this->authorize('update', $deliveryRequest);

        if (! $deliveryRequest->isDraft()) {
            return response()->json(['message' => 'Seules les demandes en brouillon peuvent recevoir des photos'], 422);
        }

        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:'.self::MAX_PHOTOS_PER_REQUEST],
            'files.*.filename' => ['required', 'string', 'max:255'],
            'files.*.content_type' => ['nullable', 'string', 'in:image/jpeg,image/png,image/webp,image/heic'],
            'files.*.file_size' => ['nullable', 'integer', 'max:10485760'],
        ]);

        if ($deliveryRequest->photos()->count() + count($request->input('files')) > self::MAX_PHOTOS_PER_REQUEST) {
            return response()->json(['message' => 'Nombre maximum de photos atteint ('.self::MAX_PHOTOS_PER_REQUEST.')'], 422);
        }

        // Signed against the client-reachable endpoint (see filesystems.s3_public).
        $disk = Storage::disk('s3_public');
        $results = [];

        foreach ($request->input('files') as $file) {
            // Never trust the client extension: whitelist it, default to jpg.
            $extension = mb_strtolower(pathinfo($file['filename'], PATHINFO_EXTENSION));
            if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
                $extension = 'jpg';
            }
            $photoKey = sprintf('requests/%d/photos/%s.%s', $deliveryRequest->id, Str::uuid(), $extension);
            $contentType = $file['content_type'] ?? 'image/jpeg';

            try {
                // Goes through the configured s3 disk, so AWS_ENDPOINT /
                // path-style (RustFS in dev) are honoured. The previous
                // hand-built S3Client ignored the endpoint entirely.
                $signed = $disk->temporaryUploadUrl($photoKey, now()->addMinutes(15), ['ContentType' => $contentType]);
            } catch (\Throwable $e) {
                report($e);

                return response()->json(['message' => 'Stockage des photos indisponible, réessayez plus tard'], 503);
            }

            $results[] = [
                'photo_key' => $photoKey,
                'upload_url' => $signed['url'],
                'headers' => $signed['headers'] ?? [],
            ];
        }

        return response()->json($results);
    }

    public function confirm(Request $request, DeliveryRequest $deliveryRequest): JsonResponse
    {
        $this->authorize('update', $deliveryRequest);

        if (! $deliveryRequest->isDraft()) {
            return response()->json(['message' => 'Seules les demandes en brouillon peuvent être confirmées'], 422);
        }

        $request->validate([
            'photo_key' => ['required', 'string', 'max:255'],
        ]);

        $photoKey = $request->input('photo_key');
        $expectedPrefix = "requests/{$deliveryRequest->id}/photos/";

        if (! str_starts_with($photoKey, $expectedPrefix) || str_contains($photoKey, '..')) {
            return response()->json(['message' => 'Le photo_key ne correspond pas à cette demande'], 422);
        }

        if ($deliveryRequest->photos()->where('file_path', $photoKey)->exists()) {
            return response()->json(['message' => 'Photo déjà confirmée'], 422);
        }

        $disk = Storage::disk(RequestPhoto::DISK_S3);

        if (! $disk->exists($photoKey)) {
            return response()->json(['message' => 'Fichier non trouvé dans le stockage, l\'upload a-t-il réussi ?'], 422);
        }

        $photo = $deliveryRequest->photos()->create([
            'disk' => RequestPhoto::DISK_S3,
            'file_path' => $photoKey,
            'file_name' => basename($photoKey),
            'file_type' => $disk->mimeType($photoKey) ?: 'image/jpeg',
            'file_size' => $disk->size($photoKey) ?: 0,
        ]);

        return response()->json([
            'message' => 'Photo confirmée avec succès',
            'photo' => new RequestPhotoResource($photo),
        ], 201);
    }

    public function store(Request $request, DeliveryRequest $deliveryRequest): JsonResponse
    {
        $this->authorize('update', $deliveryRequest);

        $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
        ]);

        try {
            $photo = $this->requestPhotoService->store($deliveryRequest, $request->file('file'));

            return response()->json([
                'message' => 'Photo uploadée',
                'photo' => new RequestPhotoResource($photo),
            ], 201);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function index(Request $request, DeliveryRequest $deliveryRequest): JsonResponse
    {
        $this->authorize('view', $deliveryRequest);

        $photos = $deliveryRequest->photos()->get();

        return response()->json(['photos' => RequestPhotoResource::collection($photos)]);
    }

    public function show(Request $request, RequestPhoto $photo)
    {
        $this->authorize('view', $photo);

        $disk = $photo->storage();

        if (! $disk->exists($photo->file_path)) {
            return response()->json(['message' => 'Fichier introuvable'], 404);
        }

        // Streamed through the API (auth header stays on our side) for both
        // the private and s3 disks.
        return $disk->response($photo->file_path, $photo->file_name, [
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function destroy(Request $request, RequestPhoto $photo): JsonResponse
    {
        $this->authorize('delete', $photo);

        try {
            $this->requestPhotoService->delete($photo);

            return response()->json(['message' => 'Photo supprimée']);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
