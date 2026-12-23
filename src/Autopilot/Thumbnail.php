<?php

namespace HueFold\Laravel\Autopilot;

use HueFold\Laravel\Client;
use HueFold\Laravel\HueFoldException;
use HueFold\Laravel\Models\AutopilotRun;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * The article's picture: made by AI, or exported from one of the owner's HueFold templates, which can
 * then be opened in HueFold, changed, and exported again. The page puts the file into the form's own
 * file input, so the site's upload code runs as always.
 */
class Thumbnail
{
    private const MAX_DOWNLOAD = 20 * 1024 * 1024;

    private const MAX_PIXELS = 40_000_000;

    private const MIME = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function __construct(private readonly Client $huefold) {}

    /** @return array{credits: ?int, available: ?int} null credits: an export, which costs no AI credits */
    public function quote(ArticleMap $map, array $request): array
    {
        if ($request['source'] === 'template') {
            return ['credits' => null, 'available' => null];
        }
        $quote = $this->huefold->ai()->estimate($this->generation($map, $request));

        return [
            'credits' => (int) ($quote['maximum_credits'] ?? $quote['credits'] ?? 0),
            'available' => isset($quote['wallet']['available']) ? (int) $quote['wallet']['available'] : null,
        ];
    }

    /** @param array{source: string, topic: string, describe: string, context: array<string, string>, picture_url?: ?string} $request */
    public function start(ArticleMap $map, string $userId, string $key, array $request): AutopilotRun
    {
        $run = AutopilotRun::begin($map->name, 'picture', $userId, $key, fn (): array => $request['source'] === 'template'
            ? ['source' => 'template', 'template' => $map->image()['template']['id'], 'fill' => $this->fill($map, $request)]
            : ['source' => 'ai', 'generation' => $this->generation($map, $request)]);
        if ($run->generation_id !== null) {
            return $run;
        }
        if ($run->request['source'] === 'ai') {
            return $this->generate($run);
        }

        // Making a design has no idempotency key, so only one request may do it: the one that made
        // the run, or the one that takes a failed run over.
        $mine = $run->wasRecentlyCreated
            || AutopilotRun::query()->whereKey($run->getKey())->where('status', 'failed')->update(['status' => 'processing', 'error' => null]) === 1;

        return $mine ? $this->export($map, $run->refresh()) : $run;
    }

    public function refresh(ArticleMap $map, AutopilotRun $run): AutopilotRun
    {
        if ($run->status !== 'processing') {
            return $run;
        }
        if ($run->generation_id === null) {
            if ($run->updated_at?->lt(now()->subMinutes(5))) {
                $run->update(['status' => 'failed', 'error' => 'The picture was not started. Try again.']);

                return $run;
            }

            // The first request took too long to answer; the same key finds the same picture.
            return $run->request['source'] === 'ai' ? $this->generate($run) : $run;
        }

        return $this->settle($run, $run->request['source'] === 'ai'
            ? $this->huefold->ai()->get($run->generation_id)
            : $this->huefold->renders()->get($run->generation_id));
    }

    /** Exports the design again, after the person changed it in HueFold. */
    public function again(ArticleMap $map, AutopilotRun $run): AutopilotRun
    {
        if (empty($run->request['design_id'])) {
            throw new HueFoldException('This picture was not made from a HueFold design.', 422, 'no_design');
        }
        $taken = AutopilotRun::query()->whereKey($run->getKey())->where('status', '!=', 'processing')
            ->update(['status' => 'processing', 'generation_id' => null, 'answer' => null, 'error' => null]);

        return $taken === 1 ? $this->export($map, $run->refresh()) : $run->refresh();
    }

    /**
     * The finished picture at the size the site wants, as [bytes, mime type, file name].
     *
     * @return array{string, string, string}
     */
    public function file(ArticleMap $map, AutopilotRun $run): array
    {
        $url = $run->status === 'completed' ? ($run->answer['url'] ?? null) : null;
        if (! is_string($url)) {
            throw new HueFoldException('This picture is not ready.', 422, 'not_ready');
        }
        $image = $map->image();
        [$bytes, $mime] = self::fit($this->download($url), $image['width'], $image['height'], $image['max_kb'] * 1024);

        return [$bytes, $mime, 'huefold-'.substr((string) $run->getKey(), 0, 8).'.'.self::MIME[$mime]];
    }

    /** Where the person changes the design. They must be signed in to HueFold with access to it. */
    public static function customizeUrl(AutopilotRun $run): ?string
    {
        $design = $run->request['design_id'] ?? null;

        return $design ? Str::before((string) config('huefold.base_url'), '/api/').'/design/'.rawurlencode($design).'/edit' : null;
    }

    private function generate(AutopilotRun $run): AutopilotRun
    {
        return $this->attempt($run, fn (): array => $this->huefold->leavingTimeouts()->ai()->generate($run->request['generation'], 'autopilot-'.$run->id));
    }

    private function export(ArticleMap $map, AutopilotRun $run): AutopilotRun
    {
        return $this->attempt($run, function () use ($map, $run): array {
            $request = $run->request;
            if (empty($request['design_id'])) {
                $design = $this->huefold->templates()->use($request['template'], $request['fill']);
                $request['design_id'] = (string) ($design['id'] ?? $design['design_id'] ?? '');
                if ($request['design_id'] === '') {
                    throw new HueFoldException('HueFold did not return the new design.', 502, 'no_design');
                }
                // Kept at once: if the export fails, trying again must not make a second design.
                $run->update(['request' => $request]);
            }
            $image = $map->image();

            return $this->huefold->renders()->create([
                'design_id' => $request['design_id'], 'format' => 'jpg', 'quality' => 90,
                'width' => $image['width'], 'height' => $image['height'],
            ]);
        });
    }

    private function attempt(AutopilotRun $run, callable $work): AutopilotRun
    {
        try {
            $result = $work();
        } catch (HueFoldException $exception) {
            if ($exception->errorCode === 'timeout' && $run->keepWaiting()) {
                return $run; // HueFold is still making it: refresh() asks again
            }
            $run->update(['status' => 'failed', 'error' => mb_substr($exception->getMessage(), 0, 500)]);
            throw $exception;
        }
        $run->update(['generation_id' => (string) ($result['id'] ?? ''), 'status' => 'processing', 'error' => null]);

        return $this->settle($run, $result);
    }

    private function settle(AutopilotRun $run, array $result): AutopilotRun
    {
        $status = $result['status'] ?? null;
        if ($status === 'completed') {
            $url = $result['output_url'] ?? collect($result['outputs'] ?? [])->firstWhere('type', 'image')['url'] ?? $result['outputs'][0]['url'] ?? null;
            $run->update(is_string($url) && $url !== ''
                ? ['status' => 'completed', 'answer' => ['url' => $url], 'credits_used' => (int) ($run->credits_used ?? 0) + (int) ($result['credits_used'] ?? 0)]
                : ['status' => 'failed', 'error' => 'HueFold finished, but gave no picture. Try again.']);
        } elseif (in_array($status, ['failed', 'cancelled'], true)) {
            $run->update(['status' => 'failed', 'error' => mb_substr((string) ($result['error'] ?? '') ?: 'The picture did not finish.', 0, 500)]);
        }

        return $run;
    }

    /** @return array<string, mixed> */
    private function generation(ArticleMap $map, array $request): array
    {
        $image = $map->image();
        $about = [];
        foreach ($map->fields() as $name => $field) {
            if (in_array($field['type'], ['title', 'subtitle', 'caption'], true) && ($request['context'][$name] ?? '') !== '') {
                $about[] = Str::limit($request['context'][$name], 250, '');
            }
        }
        $about = $about ?: array_filter([$request['topic']]);
        if ($request['describe'] === '' && $about === []) {
            throw new HueFoldException('Give the article a title first, or say what the picture should show.', 422, 'nothing_to_draw');
        }

        return array_filter([
            'mode' => 'image',
            'model_key' => $image['model'],
            'prompt' => implode("\n", array_filter([
                'A picture for the top of an article.',
                $about !== [] ? 'The article: '.implode(' ', $about) : '',
                $request['describe'] !== '' ? 'The picture shows: '.$request['describe'] : '',
                $image['style'] !== '' ? 'Style: '.$image['style'] : '',
                'No text, letters, logos or watermarks in the picture.',
            ])),
            'options' => ['aspect_ratio' => self::ratio($image['width'], $image['height'])],
        ]);
    }

    /** @return array{title?: string, slots?: array<string, string>} */
    private function fill(ArticleMap $map, array $request): array
    {
        $slots = [];
        foreach ($map->image()['template']['slots'] as $slot => $from) {
            $value = $from === 'picture' ? ($request['picture_url'] ?? null) : ($request['context'][$from] ?? null);
            // An empty one keeps what the template has.
            if (is_string($value) && $value !== '') {
                $slots[$slot] = $value;
            }
        }
        $title = collect($map->fields())->search(fn (array $field): bool => $field['type'] === 'title');

        return array_filter(['title' => Str::limit((string) ($request['context'][$title] ?? $request['topic']), 180, ''), 'slots' => $slots]);
    }

    private static function ratio(int $width, int $height): string
    {
        $ratios = ['1:1' => 1.0, '16:9' => 16 / 9, '9:16' => 9 / 16, '4:3' => 4 / 3, '3:4' => 3 / 4];
        $wanted = $width / $height;

        return (string) collect($ratios)->map(fn (float $ratio): float => abs(log($ratio / $wanted)))->sort()->keys()->first();
    }

    private function download(string $url): string
    {
        $base = (string) config('huefold.base_url');
        $origin = fn (string $address): string => implode('|', array_intersect_key((parse_url($address) ?: []) + ['port' => 0], ['scheme' => 1, 'host' => 1, 'port' => 1]));
        $ours = $origin($url) === $origin($base);
        if (! $ours && parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new HueFoldException('HueFold gave an address that is not safe to load.', 502, 'unsafe_address');
        }
        try {
            $http = Http::timeout(60)->withOptions(['allow_redirects' => false, 'progress' => function ($total, $loaded): void {
                if ($total > self::MAX_DOWNLOAD || $loaded > self::MAX_DOWNLOAD) {
                    throw new HueFoldException('The picture is too large.', 422, 'picture_too_large');
                }
            }]);
            // The key goes to HueFold's own API only, never to a file store.
            if ($ours && str_starts_with($url, rtrim($base, '/').'/')) {
                $http = $http->withToken((string) config('huefold.api_key'));
            }
            $response = $http->get($url);
        } catch (ConnectionException) {
            throw new HueFoldException('The picture could not be loaded from HueFold.', 0, 'network_error');
        }
        if (! $response->successful() || strlen($response->body()) > self::MAX_DOWNLOAD) {
            throw new HueFoldException('The picture could not be loaded from HueFold.', 502, 'download_failed');
        }

        return $response->body();
    }

    /**
     * Cut to the site's shape (never stretched) and made small enough. Without PHP's GD extension
     * the picture stays as HueFold made it.
     *
     * @return array{string, string}
     */
    private static function fit(string $bytes, int $width, int $height, int $maxBytes): array
    {
        $info = @getimagesizefromstring($bytes);
        $mime = $info['mime'] ?? '';
        if (! $info || ! isset(self::MIME[$mime]) || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new HueFoldException('HueFold did not return a picture this site can use.', 502, 'not_a_picture');
        }
        if ($info[0] === $width && $info[1] === $height && strlen($bytes) <= $maxBytes) {
            return [$bytes, $mime];
        }
        $source = function_exists('imagecreatefromstring') ? @imagecreatefromstring($bytes) : false;
        if ($source === false) {
            if (strlen($bytes) > $maxBytes) {
                throw new HueFoldException('The picture is larger than this site allows, and PHP needs its GD extension to make it smaller.', 422, 'picture_too_large');
            }

            return [$bytes, $mime];
        }
        $scale = max($width / $info[0], $height / $info[1]);
        $cutWidth = (int) round($width / $scale);
        $cutHeight = (int) round($height / $scale);
        $picture = imagecreatetruecolor($width, $height);
        imagefill($picture, 0, 0, (int) imagecolorallocate($picture, 255, 255, 255));
        imagecopyresampled($picture, $source, 0, 0, intdiv($info[0] - $cutWidth, 2), intdiv($info[1] - $cutHeight, 2), $width, $height, $cutWidth, $cutHeight);
        for ($quality = 88; $quality >= 40; $quality -= 12) {
            ob_start();
            imagejpeg($picture, null, $quality);
            $jpeg = (string) ob_get_clean();
            if (strlen($jpeg) <= $maxBytes) {
                return [$jpeg, 'image/jpeg'];
            }
        }
        throw new HueFoldException('The picture is larger than this site allows.', 422, 'picture_too_large');
    }
}
