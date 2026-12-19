<?php

namespace Webkul\Workspace\Services;

use Illuminate\Http\Response;

/**
 * Serves a lead file. With ?inline=1, file types a browser can show safely (PDF,
 * images, audio, video, plain text) open in the browser instead of downloading.
 * Everything else, and anything that could run script (HTML, SVG), always downloads.
 */
class FileResponse
{
    public const PREVIEWABLE = [
        'pdf' => 'application/pdf',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp',
        'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'm4a' => 'audio/mp4', 'ogg' => 'audio/ogg',
        'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime',
        'txt' => 'text/plain', 'csv' => 'text/plain',
    ];

    public static function name(string $name): string
    {
        return str_replace(["\r", "\n", '"', '/', '\\'], '_', basename($name)) ?: 'file';
    }

    public static function previewable(string $name): bool
    {
        return isset(self::PREVIEWABLE[strtolower(pathinfo($name, PATHINFO_EXTENSION))]);
    }

    public static function make(string $body, string $name, ?bool $inline = null): Response
    {
        $name = self::name($name);
        $type = self::PREVIEWABLE[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? null;
        $inline = ($inline ?? request()->boolean('inline')) && $type;
        $headers = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private,no-store'];

        if ($inline) {
            $headers += ['Content-Type' => $type.($type === 'text/plain' ? '; charset=utf-8' : ''), 'Content-Disposition' => 'inline; filename="'.$name.'"'];
            if ($type !== 'application/pdf') {
                // Chrome refuses to render a sandboxed PDF; every other inline type is sandboxed.
                $headers['Content-Security-Policy'] = "sandbox; default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'";
            }

            return response($body, 200, $headers);
        }

        return response($body, 200, $headers + ['Content-Type' => 'application/octet-stream', 'Content-Disposition' => 'attachment; filename="'.$name.'"']);
    }
}
