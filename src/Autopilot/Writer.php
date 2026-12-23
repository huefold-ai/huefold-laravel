<?php

namespace HueFold\Laravel\Autopilot;

use HueFold\Laravel\Client;
use HueFold\Laravel\HueFoldException;
use HueFold\Laravel\Models\AutopilotRun;

/**
 * Prices, starts and finishes a text run. HueFold does the writing; nothing is saved to the site's model.
 *
 * Writing something new is one generation. Improving or translating a long article is several, one
 * after the other: each time the page asks how it goes, the next step is taken, so no request is long.
 */
class Writer
{
    public const TASKS = ['write', 'rewrite', 'translate'];

    public function __construct(private readonly Client $huefold) {}

    /** @return array{credits: int, available: ?int, parts: int} the most it can cost, and what the wallet has */
    public function quote(ArticleMap $map, array $request): array
    {
        $parts = $this->parts($map, $request);
        $credits = 0;
        $available = null;
        foreach (['fields', 'body'] as $kind) {
            $same = array_values(array_filter($parts, fn (array $part): bool => $part['kind'] === $kind));
            if ($same === []) {
                continue;
            }
            // Parts of one kind differ only in length: price the longest and count it for each.
            usort($same, fn (array $a, array $b): int => mb_strlen($b['generation']['prompt']) <=> mb_strlen($a['generation']['prompt']));
            $quote = $this->huefold->ai()->estimate($same[0]['generation']);
            $credits += count($same) * (int) ($quote['maximum_credits'] ?? $quote['credits'] ?? 0);
            $available = isset($quote['wallet']['available']) ? (int) $quote['wallet']['available'] : $available;
        }

        return ['credits' => $credits, 'available' => $available, 'parts' => count($parts)];
    }

    /** The same key again is the same run, so a double click or a retry never pays twice. */
    public function start(ArticleMap $map, string $userId, string $key, array $request, bool $limited = true): AutopilotRun
    {
        $run = AutopilotRun::begin($map->name, 'text', $userId, $key, fn (): array => [...$request, 'parts' => $this->parts($map, $request)], $limited);

        return $run->status === 'completed' || $run->generation_id !== null ? $run : $this->advance($map, $run);
    }

    /** Asks HueFold how a running one is doing, and starts its next part when there is one. */
    public function refresh(ArticleMap $map, AutopilotRun $run): AutopilotRun
    {
        return $run->status === 'processing' ? $this->advance($map, $run) : $run;
    }

    /** Waits for the finished run. For the console, never for a web request. */
    public function finish(ArticleMap $map, string $userId, string $key, array $request, int $timeoutSeconds = 900): AutopilotRun
    {
        $until = microtime(true) + $timeoutSeconds;
        $run = $this->start($map, $userId, $key, $request, limited: false);
        while ($run->status === 'processing') {
            if (microtime(true) >= $until) {
                throw new HueFoldException("HueFold did not finish in {$timeoutSeconds} seconds.", 0, 'wait_timeout');
            }
            if (config('huefold.retry_wait', true)) {
                sleep(2);
            }
            $run = $this->refresh($map, $run);
        }
        if ($run->status !== 'completed') {
            throw new HueFoldException((string) $run->error, 422, 'autopilot_failed');
        }

        return $run;
    }

    /** One step: ask about the part that is running, or start the next one. */
    private function advance(ArticleMap $map, AutopilotRun $run): AutopilotRun
    {
        $request = $run->request;
        foreach ($request['parts'] as $i => $part) {
            if (isset($part['done'])) {
                continue;
            }
            try {
                $generation = isset($part['id'])
                    ? $this->huefold->ai()->get($part['id'])
                    // The stored request, so a retry with this key is the very same generation to HueFold.
                    : $this->huefold->leavingTimeouts()->ai()->generate($part['generation'], 'autopilot-'.$run->id.($i > 0 ? '-'.$i : ''));
            } catch (HueFoldException $exception) {
                if (isset($part['id'])) {
                    throw $exception; // only the question failed; the page asks again
                }
                $slow = $exception->errorCode === 'timeout';
                if (($slow && $run->keepWaiting()) || ($i > 0 && $exception->status === 429)) {
                    return $run; // still working, or too fast: the page asks again, with the same key
                }
                if ($slow) {
                    $exception = new HueFoldException('HueFold took too long. Try again.', 0, 'timeout');
                }
                if ($i === 0 || (! $slow && ($exception->status === 0 || $exception->status >= 500))) {
                    if ($i === 0) {
                        $run->update(['status' => 'failed', 'error' => mb_substr($exception->getMessage(), 0, 500)]);
                    }
                    throw $exception;
                }
                // Refused halfway (no credits left, say): keep what is written, leave the rest as it was.
                for ($rest = $i; $rest < count($request['parts']); $rest++) {
                    $request['parts'][$rest]['done'] = true;
                }
                $request['stopped'] = mb_substr($exception->getMessage(), 0, 300);
                break;
            }

            $request['parts'][$i]['id'] = (string) ($generation['id'] ?? '');
            $status = $generation['status'] ?? null;
            if (in_array($status, ['completed', 'failed', 'cancelled'], true)) {
                $request['parts'][$i] = [
                    'kind' => $part['kind'], 'id' => $request['parts'][$i]['id'], 'done' => true,
                    'credits' => (int) ($generation['credits_used'] ?? 0),
                    ...($status === 'completed' ? ['text' => (string) ($generation['text'] ?? '')] : ['error' => (string) ($generation['error'] ?? '') ?: 'The generation did not finish.']),
                    ...array_intersect_key($part, ['names' => 1, 'field' => 1]),
                ];
            }
            break;
        }

        $first = $request['parts'][0]['id'] ?? null;
        $run->fill(['request' => $request, 'status' => 'processing', 'error' => null, 'generation_id' => $first]);
        $open = array_filter($request['parts'], fn (array $part): bool => ! isset($part['done']));
        if ($open === []) {
            $this->settle($map, $run, $request);
        }
        $run->save();

        return $run;
    }

    private function settle(ArticleMap $map, AutopilotRun $run, array $request): void
    {
        $context = $request['context'] ?? [];
        $answer = [];
        $notes = [];
        $bodies = [];
        foreach ($request['parts'] as $part) {
            if ($part['kind'] === 'fields' && isset($part['text'])) {
                $answer += Answer::read($map, $part['names'], $part['text'], $context);
            } elseif ($part['kind'] === 'body') {
                $bodies[$part['field']][] = $part['text'] ?? null;
            }
        }
        foreach ($bodies as $name => $texts) {
            $body = new Body((string) $context[$name]);
            $joined = $body->join($texts, ($request['task'] ?? 'write') === 'translate');
            if ($joined['unchanged'] < count($texts)) {
                $answer[$name] = ['kind' => 'html', 'options' => [$joined['html']]];
                if ($body->keptBlocks() > 0) {
                    $notes[] = 'Pictures, tables, embeds and boxes are the same as before.';
                }
                if ($joined['unchanged'] > 0) {
                    $notes[] = "{$joined['unchanged']} of ".count($texts).' parts could not be changed safely and are the same as before.';
                }
            }
        }
        if (isset($request['stopped'])) {
            $notes[] = 'It stopped early: '.$request['stopped'];
        }

        $errors = array_filter(array_column($request['parts'], 'error'));
        // What was sent is no longer needed; only what was asked and what came out is kept.
        $kept = array_diff_key($request, ['parts' => 1, 'context' => 1, 'stopped' => 1]);
        $run->fill([
            'status' => $answer === [] ? 'failed' : 'completed',
            'answer' => $answer ?: null,
            'credits_used' => array_sum(array_column($request['parts'], 'credits')),
            'request' => [...$kept, 'notes' => array_values(array_unique($notes)), 'steps' => count($request['parts'])],
            'error' => $answer !== [] ? null : mb_substr(($request['stopped'] ?? reset($errors)) ?: 'HueFold answered, but not in a form Autopilot can use. Try again.', 0, 500),
        ]);
    }

    /**
     * The generations a request needs.
     *
     * @return list<array{kind: string, generation: array<string, mixed>, names?: list<string>, field?: string}>
     */
    private function parts(ArticleMap $map, array $request): array
    {
        $task = $request['task'] ?? 'write';
        if ($task === 'write') {
            return [['kind' => 'fields', 'names' => $request['fields'], 'generation' => $this->generation($map, Prompt::build($map, $request['fields'], $request))]];
        }

        $context = $request['context'] ?? [];
        $fields = array_intersect_key($map->fields(), array_flip($request['fields']));
        $filled = array_filter($fields, fn (array $field, string $name): bool => $field['type'] !== 'slug' && trim((string) ($context[$name] ?? '')) !== '', ARRAY_FILTER_USE_BOTH);
        $short = array_keys(array_filter($filled, fn (array $field): bool => $field['type'] !== 'html'));

        $parts = [];
        if ($short !== []) {
            // The slug follows its title, when both were chosen.
            $slugs = array_keys(array_filter($fields, fn (array $field): bool => $field['type'] === 'slug' && in_array($field['from'], $short, true)));
            $parts[] = ['kind' => 'fields', 'names' => [...$short, ...$slugs], 'generation' => $this->generation($map, Prompt::revise($map, $short, $request))];
        }
        foreach ($filled as $name => $field) {
            if ($field['type'] !== 'html') {
                continue;
            }
            foreach ((new Body((string) $context[$name]))->sent() as $sent) {
                $parts[] = ['kind' => 'body', 'field' => $name, 'generation' => $this->generation($map, Body::bare($sent), Prompt::reviseBody($map, $request, $sent))];
            }
        }
        if ($parts === []) {
            throw new HueFoldException('There is no text to change yet in the fields you chose.', 422, 'nothing_to_change');
        }

        return $parts;
    }

    /** @return array<string, mixed> */
    private function generation(ArticleMap $map, string $prompt, ?string $system = null): array
    {
        return array_filter([
            'mode' => 'text',
            'model_key' => $map->textModel(),
            'prompt' => $prompt,
            'options' => $system !== null ? ['system' => $system] : null,
        ]);
    }
}
