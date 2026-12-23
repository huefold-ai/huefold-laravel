<?php

namespace HueFold\Laravel\Http;

use HueFold\Laravel\Autopilot\ArticleMap;
use HueFold\Laravel\Autopilot\Thumbnail;
use HueFold\Laravel\HueFoldException;
use HueFold\Laravel\Models\AutopilotRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The panel's thumbnail part, behind the same middleware and policy as the writing. */
class ThumbnailController
{
    use AnswersAutopilot;

    public function __construct(private readonly Thumbnail $thumbnail) {}

    public function quote(Request $request, string $article): JsonResponse
    {
        $map = $this->withImage($article);
        $wish = $this->wish($request, $map);

        return $this->answer(fn (): array => $this->thumbnail->quote($map, $wish));
    }

    public function store(Request $request, string $article): JsonResponse
    {
        $map = $this->withImage($article);
        $wish = $this->wish($request, $map);
        $key = $this->key($request);
        $this->allowTime();

        return $this->answer(fn (): array => $this->present($map, $this->thumbnail->start($map, $this->userId($request), $key, $wish)));
    }

    public function show(Request $request, string $article, string $run): JsonResponse
    {
        $map = $this->withImage($article);
        $run = $this->run($request, $map, $run, 'picture');

        return $this->answer(fn (): array => $this->present($map, $this->thumbnail->refresh($map, $run)));
    }

    /** "Refresh thumbnail": export the design again after it was changed in HueFold. */
    public function again(Request $request, string $article, string $run): JsonResponse
    {
        $map = $this->withImage($article);
        $run = $this->run($request, $map, $run, 'picture');

        return $this->answer(fn (): array => $this->present($map, $this->thumbnail->again($map, $run)));
    }

    /** The picture itself, from this site: the page can then put it into the form's file input. */
    public function file(Request $request, string $article, string $run): Response|JsonResponse
    {
        $map = $this->withImage($article);
        $run = $this->run($request, $map, $run, 'picture');
        try {
            [$bytes, $mime, $name] = $this->thumbnail->file($map, $run);
        } catch (HueFoldException $exception) {
            return $this->refusal($exception);
        }

        return new Response($bytes, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function withImage(string $article): ArticleMap
    {
        $map = $this->map($article);
        abort_if($map->image() === null, 404);

        return $map;
    }

    /** @return array{source: string, topic: string, describe: string, context: array<string, string>, picture_url: ?string} */
    private function wish(Request $request, ArticleMap $map): array
    {
        $data = $request->validate([
            'source' => ['required', 'in:ai,template'],
            'topic' => ['nullable', 'string', 'max:500'],
            'describe' => ['nullable', 'string', 'max:500'],
            'context' => ['nullable', 'array'],
            'context.*' => ['nullable', 'string', 'max:200000'],
            'picture' => ['nullable', 'uuid'],
        ]);
        abort_if($data['source'] === 'template' && $map->image()['template'] === null, 422, 'No HueFold template is set up for this picture.');
        $context = [];
        foreach ($map->fields() as $name => $field) {
            $text = $field['type'] === 'html' ? '' : trim((string) ($data['context'][$name] ?? ''));
            if ($text !== '') {
                $context[$name] = mb_substr($text, 0, 1000);
            }
        }
        // Only a picture this person made here can go into the template, never an address from the page.
        $picture = isset($data['picture']) ? $this->run($request, $map, $data['picture'], 'picture') : null;

        return [
            'source' => $data['source'],
            'topic' => trim((string) ($data['topic'] ?? '')),
            'describe' => trim((string) ($data['describe'] ?? '')),
            'context' => $context,
            'picture_url' => $picture?->answer['url'] ?? null,
        ];
    }

    private function present(ArticleMap $map, AutopilotRun $run): array
    {
        return [
            'id' => $run->id,
            'status' => $run->status,
            'file' => $run->status === 'completed' ? route('huefold.autopilot.picture.file', ['article' => $map->name, 'run' => $run->id]) : null,
            'customize' => Thumbnail::customizeUrl($run),
            'credits_used' => $run->credits_used,
            'error' => $run->error,
        ];
    }
}
