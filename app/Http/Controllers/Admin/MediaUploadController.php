<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Services\MediaService;
use App\Services\MuxService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MediaUploadController extends Controller
{
    private const ALLOWED_TYPES = ['video', 'audio', 'image', 'document'];

    public function index(): View
    {
        $media = Media::query()
            ->withCount('resources')
            ->latest()
            ->paginate(30);

        return view('admin.media-library.index', compact('media'));
    }

    public function store(Request $request, MediaService $mediaService): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:'.implode(',', self::ALLOWED_TYPES)],
            'file' => ['required', 'file'],
            'destination' => ['nullable', 'string', 'in:own_server'],
        ]);

        $media = $mediaService->storeUploadedFile(
            $request->file('file'),
            $validated['type'],
            $request->file('file')->getClientOriginalName(),
            ($validated['destination'] ?? null) === 'own_server'
        );

        return response()->json([
            'id' => $media->id,
            'type' => $media->type,
            'title' => $media->title,
            'provider' => $media->provider,
            'ready' => $media->isMux() ? $media->mux_ready : true,
            'resolved_url' => $media->resolved_url,
        ]);
    }

    /**
     * Step 1 of a direct-to-Mux upload: hand the browser a signed URL so it
     * can PUT the file straight to Mux instead of routing it through our
     * own server (which was doubling the transfer and made uploads much
     * slower than Mux's own uploader).
     */
    public function directUpload(Request $request, MuxService $muxService): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:video,audio'],
            'title' => ['nullable', 'string', 'max:255'],
        ]);

        $upload = $muxService->createDirectUpload($validated['title'] ?? null, $request->headers->get('origin'));

        return response()->json($upload);
    }

    /**
     * Step 2: once the browser's PUT to Mux has finished, resolve the
     * resulting asset and create the Media record.
     */
    public function fromDirectUpload(Request $request, MuxService $muxService): JsonResponse
    {
        $validated = $request->validate([
            'upload_id' => ['required', 'string'],
            'type' => ['required', 'string', 'in:video,audio'],
            'title' => ['nullable', 'string', 'max:255'],
            'original_filename' => ['nullable', 'string', 'max:255'],
            'mime_type' => ['nullable', 'string', 'max:100'],
            'file_size' => ['nullable', 'integer'],
        ]);

        $result = $muxService->completeDirectUpload($validated['upload_id']);

        abort_unless($result['asset_id'], 422, 'The upload to Mux did not complete. Please try again.');

        $media = Media::create([
            'type' => $validated['type'],
            'source_type' => 'upload',
            'provider' => 'mux',
            'mux_asset_id' => $result['asset_id'],
            'mux_playback_id' => $result['playback_id'],
            'mux_ready' => $result['ready'],
            'original_filename' => $validated['original_filename'] ?? null,
            'mime_type' => $validated['mime_type'] ?? null,
            'file_size' => $validated['file_size'] ?? null,
            'title' => $validated['title'] ?? null,
            'created_by' => Auth::id(),
        ]);

        return response()->json([
            'id' => $media->id,
            'type' => $media->type,
            'title' => $media->title,
            'provider' => $media->provider,
            'ready' => $media->mux_ready,
            'resolved_url' => $media->resolved_url,
        ]);
    }

    public function externalVideo(Request $request, MediaService $mediaService): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'url', 'max:2048'],
        ]);

        $media = $mediaService->storeExternalVideo($validated['url']);

        return response()->json([
            'id' => $media->id,
            'type' => $media->type,
            'title' => $media->title ?: $media->url,
            'provider' => $media->provider,
            'ready' => true,
            'resolved_url' => $media->resolved_url,
        ]);
    }

    public function destroy(Media $media, MediaService $mediaService): JsonResponse
    {
        abort_if($media->resources()->exists(), 422, 'This file is already attached to a lesson.');

        $mediaService->delete($media);

        return response()->json(['deleted' => true]);
    }

    public function bulkDestroy(Request $request, MediaService $mediaService): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $items = Media::query()
            ->whereIn('id', $validated['ids'])
            ->withCount('resources')
            ->get();

        $deleted = [];
        $skipped = [];

        foreach ($items as $media) {
            if ($media->resources_count > 0) {
                $skipped[] = $media->id;

                continue;
            }

            $mediaService->delete($media);
            $deleted[] = $media->id;
        }

        return response()->json(['deleted' => $deleted, 'skipped' => $skipped]);
    }

    /**
     * Previously-uploaded local files (images/documents) the admin can
     * reattach instead of uploading the same file again.
     */
    public function libraryAssets(Request $request): JsonResponse
    {
        $type = $request->string('type', 'image')->value();
        $type = in_array($type, ['image', 'document'], true) ? $type : 'image';

        $items = Media::query()
            ->where('type', $type)
            ->where('provider', 'local')
            ->latest()
            ->limit(60)
            ->get(['id', 'title', 'storage_path'])
            ->map(fn ($media) => [
                'id' => $media->id,
                'title' => $media->title,
                'resolved_url' => $media->resolved_url,
            ])
            ->values();

        return response()->json(['data' => $items]);
    }

    public function muxAssets(Request $request, MuxService $muxService): JsonResponse
    {
        $page = max(1, (int) $request->integer('page', 1));
        $type = $request->string('type', 'video')->value();
        $type = in_array($type, ['video', 'audio'], true) ? $type : 'video';

        $assets = $muxService->listAssets(25, $page, $type);

        $existingByAssetId = Media::query()
            ->where('provider', 'mux')
            ->whereIn('mux_asset_id', collect($assets)->pluck('asset_id'))
            ->get()
            ->keyBy('mux_asset_id');

        $items = collect($assets)->map(function ($asset) use ($existingByAssetId) {
            $existing = $existingByAssetId->get($asset['asset_id']);

            return [
                'asset_id' => $asset['asset_id'],
                'playback_id' => $asset['playback_id'],
                'duration' => $asset['duration'],
                'created_at' => $asset['created_at'],
                'thumbnail_url' => $asset['playback_id'] ? "https://image.mux.com/{$asset['playback_id']}/thumbnail.png?width=160" : null,
                // A local Media record's title wins (it's the name an admin
                // chose); otherwise fall back to the original filename Mux
                // kept from upload, if there is one.
                'title' => $existing?->title ?? $asset['passthrough'] ?? null,
            ];
        })->values();

        return response()->json(['data' => $items, 'page' => $page]);
    }

    public function fromMux(Request $request, MuxService $muxService): JsonResponse
    {
        $validated = $request->validate([
            'asset_id' => ['required', 'string'],
            'type' => ['nullable', 'string', 'in:video,audio'],
            'title' => ['nullable', 'string', 'max:255'],
        ]);

        $type = $validated['type'] ?? 'video';

        $asset = $muxService->findAsset($validated['asset_id']);

        abort_unless($asset && $asset['playback_id'], 422, 'That Mux file is not available.');

        $media = Media::create([
            'type' => $type,
            'source_type' => 'upload',
            'provider' => 'mux',
            'mux_asset_id' => $asset['asset_id'],
            'mux_playback_id' => $asset['playback_id'],
            'mux_ready' => true,
            'title' => $validated['title'] ?? ('Existing Mux '.$type),
            'created_by' => Auth::id(),
        ]);

        return response()->json([
            'id' => $media->id,
            'type' => $media->type,
            'title' => $media->title,
            'provider' => $media->provider,
            'ready' => true,
            'resolved_url' => $media->resolved_url,
        ]);
    }
}
