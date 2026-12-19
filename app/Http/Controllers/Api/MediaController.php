<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PaginatesResponses;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureApiPermission;
use App\Models\Media;
use App\Services\MediaAccess;
use App\Services\MediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Photos of orders, measurements and customers.
 *
 * GET    /api/{orders|measurements|customers}/{id}/photos   list (optional ?kind=, ?page=)
 * POST   /api/{orders|measurements|customers}/{id}/photos   multipart: photo or photos[], kind, caption
 * DELETE /api/photos/{id}
 *
 * url / thumb_url are signed links to GET /media/{id} and /media/{id}/thumb, valid for 60 minutes.
 */
class MediaController extends Controller
{
    use PaginatesResponses;

    public function orderIndex(Request $request, $id)
    {
        return $this->index($request, 'order', $id);
    }

    public function orderStore(Request $request, $id)
    {
        return $this->store($request, 'order', $id);
    }

    public function measurementIndex(Request $request, $id)
    {
        return $this->index($request, 'measurement', $id);
    }

    public function measurementStore(Request $request, $id)
    {
        return $this->store($request, 'measurement', $id);
    }

    public function customerIndex(Request $request, $id)
    {
        return $this->index($request, 'customer', $id);
    }

    public function customerStore(Request $request, $id)
    {
        return $this->store($request, 'customer', $id);
    }

    private function notFound(string $type)
    {
        return response()->json(['success' => false, 'message' => ucfirst($type) . ' not found'], 404);
    }

    private function index(Request $request, string $type, $id)
    {
        $item = MediaAccess::resolve($type, $id, (int) parentId());
        if (!$item) {
            return $this->notFound($type);
        }
        if (!MediaAccess::canView(Auth::user(), $type, $item)) {
            return EnsureApiPermission::forbidden();
        }

        $query = Media::with('uploader')
            ->where('parent_id', parentId())
            ->where('attachable_type', $item->getMorphClass())
            ->where('attachable_id', $item->getKey())
            ->orderBy('id');
        if ($request->filled('kind') && in_array($request->kind, Media::KINDS, true)) {
            $query->where('kind', $request->kind);
        }

        [$rows, $meta] = $this->fetchList($query);

        return $this->listResponse($rows->map->toApi(), $meta, 'data', [
            'count' => MediaAccess::countFor($item),
            'max_photos' => Media::MAX_PER_ITEM,
        ]);
    }

    private function store(Request $request, string $type, $id)
    {
        $item = MediaAccess::resolve($type, $id, (int) parentId());
        if (!$item) {
            return $this->notFound($type);
        }

        $request->validate([
            'photo' => array_merge(['required_without:photos'], MediaService::fileRules()),
            'photos' => 'required_without:photo|array|min:1|max:' . Media::MAX_PER_ITEM,
            'photos.*' => MediaService::fileRules(),
            'kind' => 'nullable|string|in:' . implode(',', Media::KINDS),
            'caption' => 'nullable|string|max:255',
        ]);

        $kind = $request->input('kind') ?: MediaAccess::DEFAULT_KIND[$type];
        $user = Auth::user();
        if (!MediaAccess::canUpload($user, $type, $item, $kind)) {
            return EnsureApiPermission::forbidden();
        }

        $files = $request->hasFile('photos') ? (array) $request->file('photos') : [$request->file('photo')];
        $files = array_values(array_filter($files));

        $existing = MediaAccess::countFor($item);
        if ($existing + count($files) > Media::MAX_PER_ITEM) {
            return response()->json([
                'success' => false,
                'code' => 'photo_limit',
                'message' => 'A maximum of ' . Media::MAX_PER_ITEM . ' photos is allowed (' . $existing . ' already uploaded).',
            ], 422);
        }

        $saved = [];
        try {
            foreach ($files as $file) {
                $saved[] = MediaService::store($file, $item, (int) parentId(), $kind, $request->input('caption'), $user->id);
            }
        } catch (\InvalidArgumentException $e) {
            collect($saved)->each->delete();
            return response()->json(['success' => false, 'message' => 'Only JPG, PNG or WebP images are allowed.', 'errors' => ['photo' => ['Only JPG, PNG or WebP images are allowed.']]], 422);
        } catch (\Throwable $e) {
            collect($saved)->each->delete();
            Log::error('Photo upload failed: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Could not save the photo. Please try again.'], 500);
        }

        $data = collect($saved)->map(function (Media $m) use ($user) {
            $m->setRelation('uploader', $user);
            return $m->toApi();
        })->values();

        return response()->json([
            'success' => true,
            'message' => count($saved) === 1 ? 'Photo uploaded' : count($saved) . ' photos uploaded',
            'data' => $data,
            'photo' => $data->first(),
            'count' => $existing + count($saved),
        ], 201);
    }

    public function destroy($id)
    {
        $media = Media::where('parent_id', parentId())->find($id);
        if (!$media) {
            return response()->json(['success' => false, 'message' => 'Photo not found'], 404);
        }
        if (!MediaAccess::canDelete(Auth::user(), $media)) {
            return EnsureApiPermission::forbidden();
        }

        $media->delete();

        return response()->json(['success' => true, 'message' => 'Photo deleted']);
    }
}
