<?php

namespace HueFold\Laravel\Resources;

/** Exports: a design as a picture (png, jpg, webp), a GIF or a video (mp4). They run in the background. */
class Renders extends Resource
{
    /** @param array{design_id: string, format: string, quality?: int, fps?: int, width?: int, height?: int} $export */
    public function create(array $export): array
    {
        return $this->client->data('POST', '/renders', body: $export);
    }

    public function get(string $id): array
    {
        return $this->client->data('GET', '/renders/'.self::id($id));
    }

    /** @param array{limit?: int, cursor?: string, design_id?: string, status?: string} $query */
    public function list(array $query = []): array
    {
        return $this->client->page('/renders', $query);
    }

    /** Wait for the finished export. It blocks, so call it from a queued job, not a web request. */
    public function wait(string $id, int $timeoutSeconds = 300, float $intervalSeconds = 2.0): array
    {
        return $this->waitFor($id, $timeoutSeconds, $intervalSeconds);
    }
}
