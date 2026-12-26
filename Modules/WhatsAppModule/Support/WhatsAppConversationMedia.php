<?php

namespace Modules\WhatsAppModule\Support;

use App\Support\CloudStorageConfigurator;
use App\Support\StoragePathPrefix;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores social-inbox chat media on the configured disk (R2/S3 on live)
 * and resolves files that still live on the local public disk.
 */
final class WhatsAppConversationMedia
{
    public const DIR_WHATSAPP = 'whatsapp_attachments';

    public const DIR_SOCIAL_PREFIX = 'social_inbox_attachments';

    public static function disk(): string
    {
        try {
            if (function_exists('getDisk')) {
                $disk = (string) getDisk();
                if ($disk === 's3' && CloudStorageConfigurator::isConfigured()) {
                    return 's3';
                }
            }
        } catch (\Throwable) {
            // Tests and early boot can run before storage settings exist.
        }

        return 'public';
    }

    public static function isAllowedPath(?string $relativePath): bool
    {
        $relativePath = self::normalizePath($relativePath);
        if ($relativePath === '' || str_contains($relativePath, '..')) {
            return false;
        }

        return (bool) preg_match(
            '#^(?:'.preg_quote(self::DIR_WHATSAPP, '#').'|'.preg_quote(self::DIR_SOCIAL_PREFIX, '#').'/[a-z]+)/[A-Za-z0-9._-]+$#',
            $relativePath
        );
    }

    public static function put(string $relativePath, string $contents, ?string $mimeType = null): bool
    {
        $relativePath = self::normalizePath($relativePath);
        if (! self::isAllowedPath($relativePath) || $contents === '') {
            return false;
        }

        $mimeType = self::normalizeMime($mimeType) ?: self::mimeFromBytes($contents, $relativePath);
        $disk = self::disk();

        try {
            if ($disk === 's3') {
                $key = StoragePathPrefix::apply($relativePath);
                Storage::disk('s3')->put($key, $contents, [
                    'visibility' => 'public',
                    'ContentType' => $mimeType,
                ]);

                return true;
            }

            Storage::disk('public')->put($relativePath, $contents);

            return true;
        } catch (\Throwable) {
            if ($disk === 's3') {
                try {
                    Storage::disk('public')->put($relativePath, $contents);

                    return true;
                } catch (\Throwable) {
                    return false;
                }
            }

            return false;
        }
    }

    public static function storeUploadedFile(UploadedFile $file, string $dir = self::DIR_WHATSAPP): ?string
    {
        $realPath = $file->getRealPath();
        if ($realPath === false || ! is_file($realPath)) {
            return null;
        }

        $contents = file_get_contents($realPath);
        if (! is_string($contents) || $contents === '') {
            return null;
        }

        $ext = strtolower((string) ($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin'));
        $ext = preg_replace('/[^a-z0-9]+/', '', $ext) ?: 'bin';
        $path = trim($dir, '/').'/'.Str::random(40).'.'.$ext;

        return self::put($path, $contents, $file->getMimeType() ?: null) ? $path : null;
    }

    public static function url(?string $relativePath): ?string
    {
        $relativePath = self::normalizePath($relativePath);
        if (! self::isAllowedPath($relativePath)) {
            return null;
        }

        try {
            return route('admin.whatsapp.conversations.chat.media', [
                'channel' => SocialInboxChannel::current(),
                'path' => $relativePath,
            ]);
        } catch (\Throwable) {
            if (self::localExists($relativePath) && function_exists('public_storage_asset_url')) {
                return public_storage_asset_url($relativePath);
            }

            return null;
        }
    }

    public static function contents(?string $relativePath): ?string
    {
        $relativePath = self::normalizePath($relativePath);
        if (! self::isAllowedPath($relativePath)) {
            return null;
        }

        if (self::disk() === 's3' || CloudStorageConfigurator::isConfigured()) {
            foreach (StoragePathPrefix::keyVariants($relativePath) as $key) {
                try {
                    if (Storage::disk('s3')->exists($key)) {
                        $body = Storage::disk('s3')->get($key);
                        if (is_string($body) && $body !== '') {
                            return $body;
                        }
                    }
                } catch (\Throwable) {
                    // Fall through to local copies.
                }
            }
        }

        if (self::localExists($relativePath)) {
            $body = Storage::disk('public')->get($relativePath);

            return is_string($body) ? $body : null;
        }

        return null;
    }

    /**
     * @return array{path: string, cleanup: bool}|null
     */
    public static function localFilesystemPath(?string $relativePath): ?array
    {
        $relativePath = self::normalizePath($relativePath);
        if ($relativePath === '') {
            return null;
        }

        if (self::localExists($relativePath)) {
            return [
                'path' => Storage::disk('public')->path($relativePath),
                'cleanup' => false,
            ];
        }

        $contents = self::contents($relativePath);
        if ($contents === null || $contents === '') {
            return null;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'wa_media_');
        if ($tmp === false) {
            return null;
        }

        $ext = strtolower((string) pathinfo($relativePath, PATHINFO_EXTENSION));
        $target = $ext !== '' ? $tmp.'.'.$ext : $tmp;
        if ($target !== $tmp) {
            @unlink($tmp);
        }
        if (file_put_contents($target, $contents) === false) {
            @unlink($target);

            return null;
        }

        return [
            'path' => $target,
            'cleanup' => true,
        ];
    }

    public static function delete(?string $relativePath): void
    {
        $relativePath = self::normalizePath($relativePath);
        if ($relativePath === '') {
            return;
        }

        if (function_exists('media_storage_delete')) {
            media_storage_delete($relativePath);

            return;
        }

        try {
            Storage::disk('public')->delete($relativePath);
        } catch (\Throwable) {
            //
        }
    }

    public static function mimeFor(?string $relativePath, ?string $contents = null): string
    {
        $relativePath = self::normalizePath($relativePath);
        if (is_string($contents) && $contents !== '') {
            return self::mimeFromBytes($contents, $relativePath);
        }

        $ext = strtolower((string) pathinfo($relativePath, PATHINFO_EXTENSION));

        return match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'mp4' => 'video/mp4',
            'ogg', 'oga', 'opus' => 'audio/ogg',
            'mp3' => 'audio/mpeg',
            'm4a', 'aac' => 'audio/mp4',
            'wav' => 'audio/wav',
            'pdf' => 'application/pdf',
            default => 'application/octet-stream',
        };
    }

    public static function extensionFromMimeAndBytes(?string $mimeType, string $contents): string
    {
        $fromBytes = self::extensionFromBytes($contents);
        if ($fromBytes !== null) {
            return $fromBytes;
        }

        $mime = self::normalizeMime($mimeType);
        if (str_starts_with($mime, 'image/')) {
            return match ($mime) {
                'image/jpeg', 'image/jpg' => 'jpg',
                'image/png' => 'png',
                'image/gif' => 'gif',
                'image/webp' => 'webp',
                default => 'jpg',
            };
        }
        if ($mime === 'application/pdf') {
            return 'pdf';
        }
        if (str_starts_with($mime, 'video/')) {
            return 'mp4';
        }
        if (str_starts_with($mime, 'audio/')) {
            return match ($mime) {
                'audio/mpeg', 'audio/mp3' => 'mp3',
                'audio/mp4', 'audio/aac', 'audio/x-m4a' => 'm4a',
                'audio/wav', 'audio/x-wav', 'audio/wave' => 'wav',
                'audio/webm' => 'webm',
                default => 'ogg',
            };
        }

        return 'bin';
    }

    public static function localExists(string $relativePath): bool
    {
        try {
            return Storage::disk('public')->exists(self::normalizePath($relativePath));
        } catch (\Throwable) {
            return false;
        }
    }

    private static function mimeFromBytes(string $contents, string $relativePath): string
    {
        $fromBytes = self::extensionFromBytes($contents);
        if ($fromBytes === 'jpg') {
            return 'image/jpeg';
        }
        if ($fromBytes === 'png') {
            return 'image/png';
        }
        if ($fromBytes === 'gif') {
            return 'image/gif';
        }
        if ($fromBytes === 'webp') {
            return 'image/webp';
        }
        if ($fromBytes === 'ogg') {
            return 'audio/ogg';
        }
        if ($fromBytes === 'mp3') {
            return 'audio/mpeg';
        }
        if ($fromBytes === 'wav') {
            return 'audio/wav';
        }
        if ($fromBytes === 'pdf') {
            return 'application/pdf';
        }
        if ($fromBytes === 'mp4') {
            $ext = strtolower((string) pathinfo($relativePath, PATHINFO_EXTENSION));

            return in_array($ext, ['m4a', 'aac'], true) ? 'audio/mp4' : 'video/mp4';
        }

        return self::mimeFor($relativePath);
    }

    private static function extensionFromBytes(string $contents): ?string
    {
        $head = substr($contents, 0, 16);
        if (str_starts_with($head, "\xFF\xD8\xFF")) {
            return 'jpg';
        }
        if (str_starts_with($head, "\x89PNG\r\n\x1A\n")) {
            return 'png';
        }
        if (str_starts_with($head, 'GIF87a') || str_starts_with($head, 'GIF89a')) {
            return 'gif';
        }
        if (str_starts_with($head, 'RIFF') && str_contains(substr($contents, 0, 16), 'WEBP')) {
            return 'webp';
        }
        if (str_starts_with($head, 'OggS')) {
            return 'ogg';
        }
        if (str_starts_with($head, 'ID3') || str_starts_with($head, "\xFF\xFB") || str_starts_with($head, "\xFF\xF3") || str_starts_with($head, "\xFF\xF2")) {
            return 'mp3';
        }
        if (str_starts_with($head, 'RIFF') && str_contains(substr($contents, 0, 16), 'WAVE')) {
            return 'wav';
        }
        if (str_starts_with($head, '%PDF')) {
            return 'pdf';
        }
        if (strlen($contents) > 8 && substr($contents, 4, 4) === 'ftyp') {
            return 'mp4';
        }

        return null;
    }

    private static function normalizeMime(?string $mimeType): string
    {
        $mime = strtolower(trim((string) $mimeType));
        if ($mime === '') {
            return '';
        }

        return trim(explode(';', $mime, 2)[0]);
    }

    private static function normalizePath(?string $relativePath): string
    {
        return ltrim(str_replace('\\', '/', trim((string) $relativePath)), '/');
    }
}
