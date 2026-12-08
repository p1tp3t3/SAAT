<?php

namespace App\Support;

use App\Models\Attendance;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * A check-in photo for a PDF report (dompdf): a small JPEG thumbnail as a data URI, so a report of many rows stays
 * light (the photos are private files, not web addresses). Null when there is no photo or it cannot be read.
 */
class PdfPhoto
{
    /** The thumbnail's longest side, in pixels. */
    private const SIZE = 420;

    /** An image of the public folder (e.g. the logos of the report header), small, as a data URI; cached per request. */
    public static function asset(string $publicPath, int $size = 120): ?string
    {
        static $cache = [];

        return $cache[$publicPath.'@'.$size] ??= self::resize(@file_get_contents(public_path($publicPath)) ?: null, $size, 'png');
    }

    /** type: in (the Time In photo) | out (the Time Out photo). */
    public static function thumb(Attendance $attendance, string $type = 'in'): ?string
    {
        $path = $attendance->photoPath($type);
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return self::resize(Storage::disk('local')->get($path), self::SIZE, 'jpeg');
    }

    /** The image (its bytes) at most $size pixels on its longest side, as a data URI (jpeg, or png to keep transparency). */
    private static function resize(?string $bytes, int $size, string $format): ?string
    {
        if (! $bytes) {
            return null;
        }

        try {
            $image = @imagecreatefromstring($bytes);
            if (! $image) {
                return null;
            }

            $width = imagesx($image);
            $height = imagesy($image);
            $scale = min(1, $size / max($width, $height));
            $thumb = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
            if ($format === 'png') {
                imagealphablending($thumb, false);
                imagesavealpha($thumb, true);
            }
            imagecopyresampled($thumb, $image, 0, 0, 0, 0, imagesx($thumb), imagesy($thumb), $width, $height);

            // the image's bytes (the buffer is always closed, even when writing fails)
            $level = ob_get_level();
            ob_start();
            try {
                $format === 'png' ? imagepng($thumb) : imagejpeg($thumb, null, 70);
            } finally {
                $data = ob_get_level() > $level ? ob_get_clean() : '';
            }

            return 'data:image/'.$format.';base64,'.base64_encode($data);
        } catch (Throwable) {
            return null;
        }
    }
}
