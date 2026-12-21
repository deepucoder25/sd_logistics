<?php

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;

/** Uploaded files: identified by content, images re-encoded, names chosen by us. */
final class Files
{
    public const IMAGE_WIDTHS = [480, 960];
    public const SAFE_NAME = '/^[0-9a-f-]{36}(-(480|960))?\.(webp|mp4|webm)$/';

    /** Identify a file by its first bytes. The browser-supplied type and name are ignored. */
    public static function sniff(string $path): ?string
    {
        // A file that cannot be read (antivirus may hold back a harmful one) is simply not accepted.
        $b = (string) @file_get_contents($path, false, null, 0, 16);
        if (strlen($b) < 16) {
            return null;
        }
        if (str_starts_with($b, "\xFF\xD8\xFF") || str_starts_with($b, "\x89PNG\r\n\x1A\n")
            || (substr($b, 0, 4) === 'RIFF' && substr($b, 8, 4) === 'WEBP')) {
            return 'image';
        }
        if (substr($b, 4, 4) === 'ftyp') {
            return 'mp4';
        }

        return str_starts_with($b, "\x1A\x45\xDF\xA3") ? 'webm' : null;
    }

    /** The uploaded file, or null when none was chosen. */
    public static function received(?UploadedFile $file, int $maxBytes, string $tooLarge): ?UploadedFile
    {
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new ApiError(400, $tooLarge);
        }
        if (! $file->isValid()) {
            throw new ApiError(400, 'The file did not arrive completely. Please try again.');
        }
        if ($file->getSize() > $maxBytes) {
            throw new ApiError(400, $tooLarge);
        }

        return $file;
    }

    public static function uploadDir(): string
    {
        $dir = rtrim(Vp::path('uploadDir'), '/\\');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return $dir;
    }

    /**
     * Saves copies of an image as WebP, which also drops details such as where a photo was taken.
     *
     * @param array<string,array{0:int,1:int,2:int}> $copies file name => [max width, max height, quality]
     * @return array{width:int,height:int,size:int} details of the first copy
     */
    public static function saveImage(string $source, array $copies, string $error): array
    {
        $info = @getimagesize($source);
        if (! $info || $info[0] * $info[1] > 40_000_000) {
            throw new ApiError(400, $error);
        }
        @ini_set('memory_limit', '384M');
        $image = @imagecreatefromstring((string) file_get_contents($source));
        if (! $image) {
            throw new ApiError(400, $error);
        }
        // Phone cameras often store a sideways picture with a note saying which way is up.
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $turn = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($source)['Orientation'] ?? 0] ?? 0;
            if ($turn !== 0) {
                $image = imagerotate($image, $turn, 0);
            }
        }
        imagepalettetotruecolor($image);
        $width = imagesx($image);
        $height = imagesy($image);
        $first = null;
        foreach ($copies as $name => [$maxWidth, $maxHeight, $quality]) {
            $scale = min(1, $maxWidth / $width, $maxHeight / $height);
            $w = max(1, (int) round($width * $scale));
            $h = max(1, (int) round($height * $scale));
            $copy = imagecreatetruecolor($w, $h);
            imagealphablending($copy, false);
            imagesavealpha($copy, true);
            imagecopyresampled($copy, $image, 0, 0, 0, 0, $w, $h, $width, $height);
            $target = self::uploadDir() . '/' . $name;
            if (! imagewebp($copy, $target, $quality)) {
                throw new \RuntimeException('Could not write ' . $target);
            }
            $first ??= ['width' => $w, 'height' => $h, 'size' => (int) filesize($target)];
        }

        return $first;
    }

    /** Removes a stored file and its smaller copies. */
    public static function delete(string $filename): void
    {
        $stem = explode('.', $filename)[0];
        $names = [$filename, ...array_map(static fn ($w) => "{$stem}-{$w}.webp", self::IMAGE_WIDTHS)];
        foreach ($names as $name) {
            $path = self::uploadDir() . '/' . basename($name);
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
