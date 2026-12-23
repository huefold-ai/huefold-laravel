<?php

namespace HueFold\Laravel\Autopilot;

use HueFold\Laravel\HueFoldServiceProvider;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Autopilot's script and stylesheet, served by the package's own route like the editor's. */
final class Assets
{
    public const FILES = [
        'huefold-autopilot.js' => 'text/javascript; charset=utf-8',
        'huefold-autopilot.css' => 'text/css; charset=utf-8',
    ];

    public static function directory(): string
    {
        return dirname(__DIR__, 2).'/resources/autopilot';
    }

    public static function url(string $file): string
    {
        $path = self::directory().'/'.$file;

        return route('huefold.autopilot.asset', ['file' => $file]).'?v='.substr(md5((string) @filemtime($path).HueFoldServiceProvider::VERSION), 0, 10);
    }

    public static function response(string $file): BinaryFileResponse
    {
        abort_unless(isset(self::FILES[$file]) && is_file(self::directory().'/'.$file), 404);

        return response()->file(self::directory().'/'.$file, [
            'Content-Type' => self::FILES[$file],
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
