<?php

namespace HueFold\Laravel\Http;

use HueFold\Laravel\Autopilot\ArticleMap;
use HueFold\Laravel\Autopilot\Prompt;
use HueFold\Laravel\Autopilot\Writer;
use HueFold\Laravel\Client;
use HueFold\Laravel\Models\AutopilotRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * What the Autopilot panel calls. It runs behind the site's own middleware (huefold.autopilot.middleware)
 * and policy (`can`). The API key stays here; the page only ever sees the answer.
 */
class AutopilotController
{
    use AnswersAutopilot;

    /** Longest text to improve or translate; it is never cut, because the rest would be lost. */
    private const LONGEST = 60000;

    public function __construct(private readonly Writer $writer) {}

    public function quote(Request $request, string $article): JsonResponse
    {
        $map = $this->map($article);
        $brief = $this->brief($request, $map);

        return $this->answer(fn (): array => $this->writer->quote($map, $brief));
    }

    public function store(Request $request, string $article): JsonResponse
    {
        $map = $this->map($article);
        $brief = $this->brief($request, $map);
        $key = $this->key($request);
        $this->allowTime();

        return $this->answer(fn (): array => $this->present($this->writer->start($map, $this->userId($request), $key, $brief)));
    }

    public function show(Request $request, string $article, string $run): JsonResponse
    {
        $map = $this->map($article);
        $run = $this->run($request, $map, $run, 'text');
        $this->allowTime();

        return $this->answer(fn (): array => $this->present($this->writer->refresh($map, $run)));
    }

    /** HueFold's content checks on what the form holds now. They cost no credits. */
    public function check(Request $request, Client $huefold, string $article): JsonResponse
    {
        $map = $this->map($article);
        abort_if($map->urlFor('') === null, 404);
        $context = $request->validate(['context' => ['required', 'array'], 'context.*' => ['nullable', 'string', 'max:400000']])['context'];
        $text = fn (string $type): string => trim((string) ($context[$map->fieldOf($type) ?? ''] ?? ''));
        $title = $text('meta_title') ?: $text('title');
        abort_if($title === '' || $text('html') === '', 422, 'Write a title and the article first.');

        return $this->answer(function () use ($huefold, $map, $text, $title): array {
            $report = $huefold->check(array_filter([
                'title' => mb_substr($title, 0, 300),
                'description' => mb_substr($text('meta_description'), 0, 400),
                'html' => $text('html'),
                'url' => (string) $map->urlFor($text('slug')),
            ]));

            return [
                'status' => (string) ($report['status'] ?? 'pass'),
                'checks' => array_map(fn (array $check): array => [
                    'status' => (string) ($check['status'] ?? ''), 'label' => (string) ($check['label'] ?? ''),
                    'summary' => (string) ($check['summary'] ?? ''), 'notes' => array_values(array_map('strval', array_filter((array) ($check['notes'] ?? []), 'is_scalar'))),
                ], array_values((array) ($report['checks'] ?? []))),
            ];
        });
    }

    /** @return array{task: string, language: ?string, topic: string, tone: ?string, length: ?string, fields: list<string>, context: array<string, string>} */
    private function brief(Request $request, ArticleMap $map): array
    {
        $names = [...array_keys($map->fields()), ...array_keys($map->relations())];
        $data = $request->validate([
            'task' => ['nullable', Rule::in(Writer::TASKS)],
            // A name such as "Hindi" or "Portuguese (Brazil)"; it goes into the instructions.
            'language' => ['nullable', 'required_if:task,translate', 'string', 'max:40', 'regex:/^[\pL\pM ()\-]+$/u'],
            'topic' => ['nullable', 'string', 'max:500'],
            'tone' => ['nullable', Rule::in(Prompt::TONES)],
            'length' => ['nullable', Rule::in(array_keys(Prompt::WORDS))],
            'fields' => ['required', 'array', 'min:1', 'max:40'],
            'fields.*' => ['string', 'distinct', Rule::in($names)],
            'context' => ['nullable', 'array'],
            'context.*' => ['nullable', 'string', 'max:200000'],
        ]);
        $task = $data['task'] ?? 'write';
        $context = [];
        foreach ($map->fields() as $name => $field) {
            $text = trim((string) ($data['context'][$name] ?? ''));
            if ($text === '') {
                continue;
            }
            abort_if($task !== 'write' && mb_strlen($text) > self::LONGEST, 422, 'This article is too long for Autopilot. Change it in shorter pieces.');
            // A new text only looks at the start; there is no reason to keep a whole article per run.
            $context[$name] = $task === 'write' ? mb_substr($text, 0, 20000) : $text;
        }
        $topic = trim((string) ($data['topic'] ?? ''));
        abort_if($topic === '' && $context === [], 422, 'Type a topic first.');

        // Only texts can be improved or translated.
        $fields = $task === 'write' ? $data['fields'] : array_intersect($data['fields'], array_keys($map->fields()));

        return ['task' => $task, 'language' => $data['language'] ?? null, 'topic' => $topic, 'tone' => $data['tone'] ?? null, 'length' => $data['length'] ?? null, 'fields' => array_values($fields), 'context' => $context];
    }

    private function present(AutopilotRun $run): array
    {
        $answer = $run->answer ?? [];
        $parts = $run->request['parts'] ?? null;

        return [
            'id' => $run->id,
            'status' => $run->status,
            'fields' => (object) $answer,
            'missing' => $run->status === 'completed' ? array_values(array_diff($run->request['fields'], array_keys($answer))) : [],
            'progress' => $parts !== null
                ? ['done' => count(array_filter($parts, fn (array $part): bool => isset($part['done']))), 'total' => count($parts)]
                : ['done' => $run->request['steps'] ?? 1, 'total' => $run->request['steps'] ?? 1],
            'notes' => $run->request['notes'] ?? [],
            'credits_used' => $run->credits_used,
            'error' => $run->error,
        ];
    }
}
