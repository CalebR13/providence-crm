<?php

namespace App\Services\EmailBroadcasts;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Stores a picture for a broadcast message on the public image disk.
 * JPEG, PNG and WebP are re-encoded, which strips photo metadata such as GPS
 * location, applies the camera's rotation and caps the width. GIFs are kept
 * as uploaded so animation survives. Files are never overwritten or deleted.
 */
class BroadcastImageStore
{
    private const MAX_PIXELS = 40_000_000;

    private const CACHE_CONTROL = 'public, max-age=31536000, immutable';

    /**
     * @return array{url: string, width: int, height: int}
     */
    public function store(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        $info = $path ? @getimagesize($path) : false;

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
            throw new InvalidArgumentException('Upload a JPEG, PNG, GIF or WebP picture.');
        }

        [$width, $height, $type] = $info;

        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
            throw new InvalidArgumentException('That picture is too large. Use one under 40 megapixels.');
        }

        if ($type === IMAGETYPE_GIF) {
            return $this->put((string) file_get_contents($path), 'gif', 'image/gif', $width, $height);
        }

        $image = $this->load($path, $type);
        $image = $this->orient($image, $path, $type);
        $image = $this->constrain($image);

        [$bytes, $extension, $mime] = $type === IMAGETYPE_PNG
            ? [$this->encodePng($image), 'png', 'image/png']
            : [$this->encodeJpeg($image), 'jpg', 'image/jpeg'];

        return $this->put($bytes, $extension, $mime, imagesx($image), imagesy($image));
    }

    /**
     * @return array{url: string, width: int, height: int}
     */
    private function put(string $bytes, string $extension, string $mime, int $width, int $height): array
    {
        $disk = Storage::disk(config('email_broadcasts.images.disk'));
        $directory = trim((string) config('email_broadcasts.images.directory'), '/');

        // The size in the name gives Outlook a width (see BroadcastBodyRenderer).
        $path = ltrim($directory.'/'.now()->format('Y/m').'/'.Str::lower((string) Str::ulid()).'-'.$width.'x'.$height.'.'.$extension, '/');

        $disk->put($path, $bytes, [
            'ContentType' => $mime,
            'CacheControl' => self::CACHE_CONTROL,
        ]);

        return [
            'url' => $disk->url($path),
            'width' => $width,
            'height' => $height,
        ];
    }

    private function load(string $path, int $type): GdImage
    {
        $image = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };

        if (! $image instanceof GdImage) {
            throw new InvalidArgumentException('That picture could not be read. Try saving it as a JPEG or PNG.');
        }

        return $image;
    }

    /**
     * Phone photos are often stored sideways with an EXIF rotation flag,
     * which re-encoding would otherwise drop.
     */
    private function orient(GdImage $image, string $path, int $type): GdImage
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $image;
        }

        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    private function constrain(GdImage $image): GdImage
    {
        $maxWidth = (int) config('email_broadcasts.images.max_width', 1200);
        $width = imagesx($image);

        if ($width <= $maxWidth) {
            return $image;
        }

        $scaled = imagescale($image, $maxWidth, max(1, (int) round(imagesy($image) * $maxWidth / $width)), IMG_BICUBIC);

        return $scaled instanceof GdImage ? $scaled : $image;
    }

    private function encodePng(GdImage $image): string
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        imagepng($image, null, 9);

        return (string) ob_get_clean();
    }

    /**
     * JPEG has no transparency; flatten onto white so transparent WebP
     * areas don't turn black.
     */
    private function encodeJpeg(GdImage $image): string
    {
        $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($flat, 0, 0, (int) imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
        imageinterlace($flat, true);

        ob_start();
        imagejpeg($flat, null, 85);

        return (string) ob_get_clean();
    }
}
