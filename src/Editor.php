<?php

namespace HueFold\Laravel;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * HueFold's document editor (@huefold/editor) for Blade forms: <x-huefold::editor name="content" />.
 *
 * The package ships the editor's script and stylesheet. By default they are served by the package's
 * own route; set huefold.editor.asset_url to serve them yourself (for example after
 * `php artisan vendor:publish --tag=huefold-editor`, use '/vendor/huefold-editor').
 */
class Editor
{
    /** The files the asset route may serve. */
    public const FILES = [
        'huefold-editor.js' => 'text/javascript; charset=utf-8',
        'huefold-editor.css' => 'text/css; charset=utf-8',
    ];

    public static function directory(): string
    {
        return dirname(__DIR__).'/resources/editor';
    }

    /** A cache-busting URL for one of the editor's files. */
    public static function assetUrl(string $file): string
    {
        $path = self::directory().'/'.$file;
        $version = is_file($path) ? substr(md5((string) filemtime($path).HueFoldServiceProvider::VERSION), 0, 10) : HueFoldServiceProvider::VERSION;
        $base = rtrim((string) config('huefold.editor.asset_url', ''), '/');

        return ($base !== '' ? $base.'/'.$file : route('huefold.editor.asset', ['file' => $file])).'?v='.$version;
    }

    public static function response(string $file): BinaryFileResponse
    {
        abort_unless(isset(self::FILES[$file]) && is_file(self::directory().'/'.$file), 404);

        return response()->file(self::directory().'/'.$file, [
            'Content-Type' => self::FILES[$file],
            // The URL carries ?v=, so a new release is a new URL.
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
