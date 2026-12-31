<?php

namespace HueFold\Laravel;

use HueFold\Laravel\Resources\Ai;
use HueFold\Laravel\Resources\Audio;
use HueFold\Laravel\Resources\BrandKits;
use HueFold\Laravel\Resources\Boards;
use HueFold\Laravel\Resources\Cartoons;
use HueFold\Laravel\Resources\Designs;
use HueFold\Laravel\Resources\Detectors;
use HueFold\Laravel\Resources\Documents;
use HueFold\Laravel\Resources\Erasers;
use HueFold\Laravel\Resources\Fills;
use HueFold\Laravel\Resources\Headshots;
use HueFold\Laravel\Resources\MotionGraphics;
use HueFold\Laravel\Resources\Notes;
use HueFold\Laravel\Resources\Pdfs;
use HueFold\Laravel\Resources\Presentations;
use HueFold\Laravel\Resources\Renders;
use HueFold\Laravel\Resources\Sheets;
use HueFold\Laravel\Resources\StickyNotes;
use HueFold\Laravel\Resources\Stories;
use HueFold\Laravel\Resources\Templates;
use HueFold\Laravel\Resources\ThreeD;
use HueFold\Laravel\Resources\Video;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * HueFold's developer API from your server, with a secret key (HUEFOLD_API_KEY):
 * designs, templates, exports, AI and content checks. Each call acts for the workspace
 * that made the key, within the key's scopes.
 */
class Client
{
    private const RETRY_STATUS = [429, 502, 503, 504];

    private bool $repeatsTimeouts = true;

    /**
     * For web requests that must stay short: a call HueFold is still working on after
     * `huefold.timeout` seconds ends with the error code `timeout` instead of being sent again at
     * once. Send it again later with the same idempotency key to pick the work up.
     */
    public function leavingTimeouts(): static
    {
        $client = clone $this;
        $client->repeatsTimeouts = false;

        return $client;
    }

    public function designs(): Designs
    {
        return new Designs($this);
    }

    public function templates(): Templates
    {
        return new Templates($this);
    }

    public function renders(): Renders
    {
        return new Renders($this);
    }

    public function ai(): Ai
    {
        return new Ai($this);
    }

    public function brandKits(): BrandKits
    {
        return new BrandKits($this);
    }

    /** Clips on a design's timeline. Edited through the design's operations. */
    public function video(): Video
    {
        return new Video($this);
    }

    /** A design's soundtrack. Edited through the design's operations. */
    public function audio(): Audio
    {
        return new Audio($this);
    }

    /** Magic Eraser: take something out of a photo and repaint behind it. */
    public function erasers(): Erasers
    {
        return new Erasers($this);
    }

    /** Magic Fill: put something into a photo, or extend one. */
    public function fills(): Fills
    {
        return new Fills($this);
    }

    /** Headshot Studio: a professional portrait from an ordinary photo. */
    public function headshots(): Headshots
    {
        return new Headshots($this);
    }

    /** The detectors: check a picture against a recipe. */
    public function detectors(): Detectors
    {
        return new Detectors($this);
    }

    /** Cartoon Studio: a drawn version of a person, and poses of them. */
    public function cartoons(): Cartoons
    {
        return new Cartoons($this);
    }

    /** 3D Element Studio. */
    public function threeD(): ThreeD
    {
        return new ThreeD($this);
    }

    public function documents(): Documents
    {
        return new Documents($this);
    }

    public function sheets(): Sheets
    {
        return new Sheets($this);
    }

    public function presentations(): Presentations
    {
        return new Presentations($this);
    }

    /** Margin Notes. */
    public function notes(): Notes
    {
        return new Notes($this);
    }

    /** Titles, lower thirds and animated marks, kept as recipes rather than video. */
    public function motionGraphics(): MotionGraphics
    {
        return new MotionGraphics($this);
    }

    /** Story Studio: outline, build into a design's pages, then make the media. */
    public function stories(): Stories
    {
        return new Stories($this);
    }

    /** PDF Studio: render a design, run the PDF tools, open a PDF as a design. */
    public function pdfs(): Pdfs
    {
        return new Pdfs($this);
    }

    /** Sticky Notes Studio: styles, boards and notes on a design. */
    public function stickyNotes(): StickyNotes
    {
        return new StickyNotes($this);
    }

    /** Whiteboards. They save against their own revision, not the operation log. */
    public function boards(): Boards
    {
        return new Boards($this);
    }

    /** @param array{title: string, html: string, url: string, description?: string, kind?: string, indexable?: bool} $page */
    public function check(array $page): array
    {
        return $this->data('POST', '/content/checks', body: $page);
    }

    /** List one of your live pages, so duplicate checks compare drafts with it. */
    public function addPage(string $url, string $html): array
    {
        return $this->data('POST', '/content/pages', body: ['url' => $url, 'html' => $html]);
    }

    /** The `data` of an answer. */
    public function data(string $method, string $path, array $query = [], ?array $body = null, ?string $idempotencyKey = null): array
    {
        return (array) ($this->request($method, $path, $query, $body, $idempotencyKey)->json('data') ?? []);
    }

    /** One page of a list: ['data' => [...], 'meta' => ['next_cursor' => ?string, 'has_more' => bool]]. */
    public function page(string $path, array $query = []): array
    {
        $answer = (array) $this->request('GET', $path, $query)->json();

        return ['data' => (array) ($answer['data'] ?? []), 'meta' => (array) ($answer['meta'] ?? ['next_cursor' => null, 'has_more' => false])];
    }

    /**
     * One request. Gateway errors and network errors are retried only where a retry is safe:
     * GET, PUT, DELETE, or a POST that carries an idempotency key. A rate limit (429) is always
     * retried, because a refused request did not run.
     *
     * HueFold honours an idempotency key on AI generation and on batches only. On any other
     * POST a repeat runs the action again, so pass a key only to those two.
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null, ?string $idempotencyKey = null): Response
    {
        $key = (string) config('huefold.api_key');
        if ($key === '') {
            throw new HueFoldException('Set HUEFOLD_API_KEY (a secret hf_live_ or hf_test_ key).', 0, 'missing_api_key');
        }
        $method = strtoupper($method);
        $url = rtrim((string) config('huefold.base_url'), '/').'/'.ltrim($path, '/');
        $query = array_filter($query, fn ($value) => $value !== null);
        $safe = in_array($method, ['GET', 'PUT', 'DELETE'], true) || $idempotencyKey !== null;
        $tries = 1 + max(0, (int) config('huefold.retries', 2));

        for ($attempt = 1; ; $attempt++) {
            try {
                $pending = Http::withToken($key)->acceptJson()->timeout((int) config('huefold.timeout', 30))
                    ->withUserAgent('huefold-laravel/'.HueFoldServiceProvider::VERSION)
                    ->withHeaders($idempotencyKey !== null ? ['Idempotency-Key' => $idempotencyKey] : []);
                $response = match ($method) {
                    'GET' => $pending->get($url, $query),
                    'DELETE' => $pending->delete($url, $body ?? []),
                    default => $pending->withQueryParameters($query)->send($method, $url, ['json' => $body ?? (object) []]),
                };
            } catch (ConnectionException $exception) {
                // cURL 28: connected, or tried to, and no answer in time.
                $timedOut = str_contains($exception->getMessage(), 'cURL error 28');
                if ($timedOut && $safe && ! $this->repeatsTimeouts) {
                    throw new HueFoldException('HueFold is still working on it.', 0, 'timeout');
                }
                if ($safe && $attempt < $tries) {
                    usleep($this->backoff($attempt));

                    continue;
                }
                throw new HueFoldException('HueFold could not be reached: '.$exception->getMessage(), 0, 'network_error');
            }
            if ($attempt < $tries && ($response->status() === 429 || ($safe && in_array($response->status(), self::RETRY_STATUS, true)))) {
                $after = (int) $response->header('Retry-After');
                usleep($after > 0 ? min($after, 30) * 1_000_000 : $this->backoff($attempt));

                continue;
            }
            if ($response->failed()) {
                throw self::refusal($response);
            }

            return $response;
        }
    }

    public static function refusal(Response $response): HueFoldException
    {
        $error = (array) ($response->json('error') ?? []);

        return new HueFoldException(
            is_string($error['message'] ?? null) ? $error['message'] : 'HueFold answered HTTP '.$response->status().'.',
            $response->status(),
            is_string($error['code'] ?? null) ? $error['code'] : 'http_error',
            is_array($error['details'] ?? null) ? $error['details'] : [],
            is_string($error['request_id'] ?? null) ? $error['request_id'] : ($response->header('X-Request-Id') ?: null),
        );
    }

    /** Microseconds: 0.5 s, 1 s, 2 s … with a little jitter. Zero under test (huefold.retry_wait false). */
    private function backoff(int $attempt): int
    {
        return config('huefold.retry_wait', true) ? min(8_000_000, 500_000 * 2 ** ($attempt - 1)) + random_int(0, 250_000) : 0;
    }
}
