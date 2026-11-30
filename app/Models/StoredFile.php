<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A private upload kept in the database (base64) so it survives redeploys on hosts with an
 * ephemeral disk (adapted from Sistem Syarikat). Files are only ever streamed through
 * authorised routes — there is no public URL.
 */
#[Fillable(['original_name', 'mime', 'size', 'data', 'uploaded_by'])]
#[Hidden(['data'])]
class StoredFile extends Model
{
    public const MAX_IMAGE_EDGE = 1600;

    /**
     * Stores an image (re-encoded to strip metadata and anything hidden inside it) or a PDF.
     */
    public static function storeUpload(UploadedFile $file, string $field = 'file'): self
    {
        $mime = $file->getMimeType();
        $name = mb_substr($file->getClientOriginalName() ?: 'upload', 0, 200);

        if ($mime === 'application/pdf') {
            $binary = (string) file_get_contents($file->getRealPath());

            if (! str_starts_with($binary, '%PDF-')) {
                throw ValidationException::withMessages([$field => 'This PDF file is not valid.']);
            }

            return static::persist($binary, 'application/pdf', $name);
        }

        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            [$binary, $outMime] = self::reencodeImage($file->getRealPath(), $mime, $field);

            return static::persist($binary, $outMime, preg_replace('/\.[^.]+$/', '', $name).($outMime === 'image/png' ? '.png' : '.jpg'));
        }

        throw ValidationException::withMessages([$field => 'Only JPG, JPEG, PNG or PDF files are allowed.']);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function reencodeImage(string $path, string $mime, string $field): array
    {
        $info = @getimagesize($path);

        if (! $info || ! function_exists('imagecreatefromstring')) {
            if (! $info) {
                throw ValidationException::withMessages([$field => 'This image could not be read.']);
            }

            return [(string) file_get_contents($path), $mime];
        }

        $source = @imagecreatefromstring((string) file_get_contents($path));

        if (! $source) {
            throw ValidationException::withMessages([$field => 'This image could not be read.']);
        }

        [$width, $height] = [imagesx($source), imagesy($source)];
        $scale = min(1, self::MAX_IMAGE_EDGE / max($width, $height));
        $target = imagescale($source, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));

        ob_start();
        if ($mime === 'image/png') {
            imagesavealpha($target, true);
            imagepng($target, null, 7);
            $outMime = 'image/png';
        } else {
            imagejpeg($target, null, 82);
            $outMime = 'image/jpeg';
        }

        return [(string) ob_get_clean(), $outMime];
    }

    private static function persist(string $binary, string $mime, string $name): self
    {
        return static::create([
            'original_name' => $name,
            'mime' => $mime,
            'size' => strlen($binary),
            'data' => base64_encode($binary),
            'uploaded_by' => auth()->id(),
        ]);
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    public function response(bool $download = false, ?string $downloadName = null): Response
    {
        $name = addcslashes($downloadName ?? $this->original_name, '"\\');

        $headers = [
            'Content-Type' => $this->mime,
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=600',
        ];

        if ($this->mime !== 'application/pdf') {
            $headers['Content-Security-Policy'] = 'sandbox';
        }

        return response(base64_decode($this->data), 200, $headers);
    }
}
