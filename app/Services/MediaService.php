<?php

namespace App\Services;

use App\Models\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores uploaded photos on the private disk.
 *
 * With GD available the image is re-encoded (which also strips EXIF/GPS metadata), downscaled to
 * MAX_SIDE on its longest side and a THUMB_SIDE thumbnail is written next to it. Without GD the
 * file is stored as uploaded and the thumbnail URL falls back to the full image.
 */
class MediaService
{
    public const DISK = 'private';
    public const MAX_SIDE = 1600;
    public const THUMB_SIDE = 400;
    public const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    /** Validation rules for one photo upload. */
    public static function fileRules(): array
    {
        return ['file', 'mimes:jpg,jpeg,png,webp', 'max:8192'];
    }

    public static function gdAvailable(): bool
    {
        return extension_loaded('gd') && function_exists('imagecreatefromstring');
    }

    /** Save an uploaded photo for $attachable and return the Media record. */
    public static function store(UploadedFile $file, Model $attachable, int $parentId, string $kind, ?string $caption, ?int $uploadedBy): Media
    {
        $name = safeUploadName($file, self::ALLOWED_EXTENSIONS);
        if ($name === null) {
            throw new \InvalidArgumentException('Unsupported image file.');
        }

        $disk = Storage::disk(self::DISK);
        $dir = 'media/' . $parentId . '/' . now()->format('Y/m');
        $path = $dir . '/' . $name;
        $thumbPath = null;
        $width = null;
        $height = null;
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $size = (int) $file->getSize();

        $processed = self::gdAvailable() ? self::process($file) : null;

        if ($processed !== null) {
            $ext = $processed['ext'];
            $name = Str::beforeLast($name, '.') . '.' . $ext;
            $path = $dir . '/' . $name;
            $disk->put($path, $processed['main']);
            $size = strlen($processed['main']);
            $mime = $processed['mime'];
            $width = $processed['width'];
            $height = $processed['height'];
            if ($processed['thumb'] !== null) {
                $thumbPath = $dir . '/thumbs/' . $name;
                $disk->put($thumbPath, $processed['thumb']);
            }
        } else {
            $disk->putFileAs($dir, $file, $name);
            $info = @getimagesize($file->getRealPath());
            if ($info) {
                $width = $info[0];
                $height = $info[1];
            }
        }

        return Media::create([
            'parent_id' => $parentId,
            'attachable_type' => $attachable->getMorphClass(),
            'attachable_id' => $attachable->getKey(),
            'kind' => $kind,
            'caption' => $caption !== null ? Str::limit(strip_tags($caption), 250, '') : null,
            'disk' => self::DISK,
            'path' => $path,
            'thumb_path' => $thumbPath,
            'original_name' => Str::limit(basename((string) $file->getClientOriginalName()), 250, ''),
            'mime' => $mime,
            'size' => $size,
            'width' => $width,
            'height' => $height,
            'uploaded_by' => $uploadedBy,
        ]);
    }

    /**
     * Decode, orient, downscale and re-encode. Returns null when GD cannot read the file
     * (the original is then stored unchanged).
     */
    private static function process(UploadedFile $file): ?array
    {
        $raw = @file_get_contents($file->getRealPath());
        if ($raw === false || $raw === '') {
            return null;
        }
        $info = @getimagesizefromstring($raw);
        if (!$info) {
            return null;
        }
        $type = $info[2];
        $image = @imagecreatefromstring($raw);
        if (!$image) {
            return null;
        }

        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($file->getRealPath());
            $orientation = (int) ($exif['Orientation'] ?? 1);
            $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
            if ($angle !== 0) {
                $rotated = imagerotate($image, $angle, 0);
                if ($rotated) {
                    $image = $rotated;
                }
            }
        }

        if ($type === IMAGETYPE_PNG) {
            $format = ['ext' => 'png', 'mime' => 'image/png'];
        } elseif ($type === IMAGETYPE_WEBP && function_exists('imagewebp')) {
            $format = ['ext' => 'webp', 'mime' => 'image/webp'];
        } else {
            $format = ['ext' => 'jpg', 'mime' => 'image/jpeg'];
        }

        $main = self::resize($image, self::MAX_SIDE);
        $thumb = self::resize($image, self::THUMB_SIDE);

        $result = [
            'ext' => $format['ext'],
            'mime' => $format['mime'],
            'width' => imagesx($main),
            'height' => imagesy($main),
            'main' => self::encode($main, $format['ext'], 82),
            'thumb' => self::encode($thumb, $format['ext'], 75),
        ];

        // GdImage objects are freed automatically (PHP 8+).
        return $result['main'] === '' ? null : $result;
    }

    /** Copy scaled so the longest side is at most $max (the same image when already small). */
    private static function resize($image, int $max)
    {
        $w = imagesx($image);
        $h = imagesy($image);
        if (max($w, $h) <= $max) {
            return $image;
        }
        $ratio = $max / max($w, $h);
        $nw = max(1, (int) round($w * $ratio));
        $nh = max(1, (int) round($h * $ratio));
        $copy = imagecreatetruecolor($nw, $nh);
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $copy;
    }

    private static function encode($image, string $ext, int $quality): string
    {
        ob_start();
        if ($ext === 'png') {
            imagesavealpha($image, true);
            imagepng($image, null, 6);
        } elseif ($ext === 'webp') {
            imagewebp($image, null, $quality);
        } else {
            // Flatten transparency onto white for JPEG.
            $w = imagesx($image);
            $h = imagesy($image);
            $flat = imagecreatetruecolor($w, $h);
            imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
            imagecopy($flat, $image, 0, 0, 0, 0, $w, $h);
            imageinterlace($flat, true);
            imagejpeg($flat, null, $quality);
        }

        return (string) ob_get_clean();
    }
}
