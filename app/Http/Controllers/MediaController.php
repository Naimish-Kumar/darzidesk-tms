<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Services\MediaAccess;
use App\Services\MediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Serves private photos through signed URLs, plus the web gallery's upload / delete actions.
 */
class MediaController extends Controller
{
    /** GET /media/{media} — the route carries the "signed" middleware (403 when missing/expired/tampered). */
    public function show($media)
    {
        return $this->serve($media, false);
    }

    /** GET /media/{media}/thumb — signed. */
    public function thumb($media)
    {
        return $this->serve($media, true);
    }

    private function serve($id, bool $thumb)
    {
        $media = Media::find($id);
        if (!$media) {
            abort(404);
        }
        $path = $thumb && $media->thumb_path ? $media->thumb_path : $media->path;
        $disk = Storage::disk($media->disk ?: MediaService::DISK);
        if (!$disk->exists($path)) {
            abort(404);
        }

        return $disk->response($path, null, [
            'Content-Type' => $media->mime ?: 'application/octet-stream',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** POST /media-upload/{type}/{id} (web gallery). */
    public function upload(Request $request, string $type, $id)
    {
        if (!in_array($type, MediaAccess::TYPES, true)) {
            abort(404);
        }
        $item = MediaAccess::resolve($type, $id, (int) parentId());
        if (!$item) {
            abort(404);
        }

        $request->validate([
            'photos' => 'required|array|min:1|max:' . Media::MAX_PER_ITEM,
            'photos.*' => MediaService::fileRules(),
            'kind' => 'nullable|string|in:' . implode(',', Media::KINDS),
            'caption' => 'nullable|string|max:255',
        ]);

        $kind = $request->input('kind') ?: MediaAccess::DEFAULT_KIND[$type];
        if (!MediaAccess::canUpload(Auth::user(), $type, $item, $kind)) {
            return redirect()->back()->with('error', __('Permission denied.'));
        }

        $files = array_values(array_filter((array) $request->file('photos')));
        if (MediaAccess::countFor($item) + count($files) > Media::MAX_PER_ITEM) {
            return redirect()->back()->with('error', __('A maximum of :n photos is allowed.', ['n' => Media::MAX_PER_ITEM]));
        }

        try {
            foreach ($files as $file) {
                MediaService::store($file, $item, (int) parentId(), $kind, $request->input('caption'), Auth::id());
            }
        } catch (\Throwable $e) {
            Log::warning('Web photo upload failed: ' . $e->getMessage());
            return redirect()->back()->with('error', __('Could not save the photo.'));
        }

        return redirect()->back()->with('success', __('Photo uploaded successfully.'));
    }

    /** DELETE /media-upload/{media} (web gallery). */
    public function destroy($media)
    {
        $media = Media::where('parent_id', parentId())->find($media);
        if (!$media) {
            abort(404);
        }
        if (!MediaAccess::canDelete(Auth::user(), $media)) {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
        $media->delete();

        return redirect()->back()->with('success', __('Photo deleted.'));
    }
}
