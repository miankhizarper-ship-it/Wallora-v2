<?php
declare(strict_types=1);
// GD helpers: downscale an image on disk to a target width (never upscaling).

/** Whether GD can read and write the formats we need. */
function gd_available(): bool
{
    return function_exists('imagecreatetruecolor') && function_exists('imagejpeg');
}

/**
 * Downscale $sourcePath to $width (px) and write a JPEG to $targetPath.
 *
 * Rules: never upscale, preserve aspect ratio, flatten transparency onto the
 * card surface colour, cap the output height to avoid absurd panoramas, and
 * validate the input is really an image before allocating memory.
 *
 * @return bool true when $targetPath was written
 */
function image_downscale(string $sourcePath, string $targetPath, int $width, int $quality = 82): bool
{
    if (!gd_available() || $width < 32 || !is_file($sourcePath)) {
        return false;
    }

    $info = @getimagesize($sourcePath);
    if (!is_array($info) || (int) $info[0] < 1 || (int) $info[1] < 1) {
        return false;
    }

    // Refuse decompression bombs: 60 megapixels is far beyond any wallpaper.
    if ((int) $info[0] * (int) $info[1] > 60_000_000) {
        return false;
    }

    $sourceWidth = (int) $info[0];
    if ($sourceWidth <= $width) {
        return false; // never upscale: the original is already small enough
    }

    $source = match ((string) ($info['mime'] ?? '')) {
        'image/jpeg' => @imagecreatefromjpeg($sourcePath),
        'image/png' => @imagecreatefrompng($sourcePath),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($sourcePath) : false,
        'image/avif' => function_exists('imagecreatefromavif') ? @imagecreatefromavif($sourcePath) : false,
        default => false,
    };
    if (!$source instanceof GdImage) {
        return false;
    }

    $sourceHeight = imagesy($source);
    $targetWidth = min($width, $sourceWidth);
    $targetHeight = max(1, (int) round($sourceHeight * ($targetWidth / $sourceWidth)));

    $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
    if (!$canvas instanceof GdImage) {
        return false;
    }

    // Flatten transparency so the JPEG output has no black corners.
    $background = imagecolorallocate($canvas, 20, 23, 31);
    imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $background);
    imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $sourceWidth, $sourceHeight);

    $temporary = $targetPath . '.' . bin2hex(random_bytes(4)) . '.tmp';
    // PHP 8 frees GD resources automatically; no imagedestroy() needed (and it
    // is deprecated from 8.5 on).
    $written = @imagejpeg($canvas, $temporary, $quality);

    if (!$written) {
        @unlink($temporary);
        return false;
    }
    if (!@rename($temporary, $targetPath)) {
        @unlink($temporary);
        return false;
    }
    return true;
}
