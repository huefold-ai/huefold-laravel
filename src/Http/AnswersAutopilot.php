<?php

namespace HueFold\Laravel\Http;

use HueFold\Laravel\Autopilot\ArticleMap;
use HueFold\Laravel\HueFoldException;
use HueFold\Laravel\Models\AutopilotRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What Autopilot's controllers share: the site's policy, whose run it is, and HueFold's refusals. */
trait AnswersAutopilot
{
    private function map(string $article): ArticleMap
    {
        $map = ArticleMap::find($article);
        abort_if($map === null, 404);
        abort_unless($map->allowed(), 403, 'You may not write this kind of article.');

        return $map;
    }

    private function userId(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();
        abort_if($id === null, 401);

        return (string) $id;
    }

    /** A run of this person, for this article and of this kind; anything else is not found. */
    private function run(Request $request, ArticleMap $map, string $id, string $kind): AutopilotRun
    {
        $run = AutopilotRun::query()->where('article', $map->name)->where('user_id', $this->userId($request))->findOrFail($id);
        abort_unless($run->kind() === $kind, 404);

        return $run;
    }

    private function key(Request $request): string
    {
        return $request->validate(['key' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{16,64}$/']])['key'];
    }

    /** A generation can take longer than the usual script limit. */
    private function allowTime(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }
    }

    /** HueFold's refusals as this site's own answers: a 401 there must not look like a signed-out person here. */
    private function answer(callable $work): JsonResponse
    {
        try {
            return new JsonResponse(['data' => $work()], 200, ['Cache-Control' => 'no-store']);
        } catch (HueFoldException $exception) {
            return $this->refusal($exception);
        }
    }

    private function refusal(HueFoldException $exception): JsonResponse
    {
        $status = $exception->status === 429 ? 429 : ($exception->status >= 400 && $exception->status < 500 ? 422 : 502);

        $message = $exception->errorCode === 'network_error' ? 'HueFold could not be reached. Try again in a moment.' : $exception->getMessage();

        return new JsonResponse(['message' => $message, 'code' => $exception->errorCode], $status, ['Cache-Control' => 'no-store']);
    }
}
