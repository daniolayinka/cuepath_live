<?php

namespace App;

use Illuminate\Support\Facades\File;

class EditorialImage
{
    public const WIDTHS = [480, 960, 1600];

    public function rendition(string $original, int $width): ?string
    {
        if (! in_array($width, self::WIDTHS, true) || ! is_file($original)) {
            return null;
        }
        $target = $original.'.'.$width.'.webp';
        if (is_file($target)) {
            return $target;
        }
        if (is_file($target.'.original')) {
            return null;
        }
        $size = @getimagesize($original);
        if (! $size || $size[0] * $size[1] > 16000000 || ! function_exists('imagewebp')) {
            return null;
        }
        $source = match ($size[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($original),
            IMAGETYPE_PNG => @imagecreatefrompng($original),
            IMAGETYPE_WEBP => @imagecreatefromwebp($original),
            default => false,
        };
        if (! $source) {
            return null;
        }
        if ($size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $orientation = (int) (@exif_read_data($original)['Orientation'] ?? 1);
            if (in_array($orientation, [2, 4, 5, 7], true)) {
                imageflip($source, IMG_FLIP_HORIZONTAL);
            }
            $rotation = match ($orientation) {
                3, 4 => 180, 5, 8 => 90, 6, 7 => -90, default => 0
            };
            if ($rotation) {
                $source = imagerotate($source, $rotation, 0);
            }
        }
        $scale = min(1, $width / imagesx($source), 2000 / imagesy($source));
        $image = imagecreatetruecolor(max(1, (int) round(imagesx($source) * $scale)), max(1, (int) round(imagesy($source) * $scale)));
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagecopyresampled($image, $source, 0, 0, 0, 0, imagesx($image), imagesy($image), imagesx($source), imagesy($source));
        ob_start();
        try {
            if (! imagewebp($image, null, 78)) {
                return null;
            }
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (! $bytes) {
            return null;
        }
        if (strlen($bytes) >= filesize($original)) {
            File::replace($target.'.original', '');

            return null;
        }
        File::replace($target, $bytes);

        return $target;
    }
}
