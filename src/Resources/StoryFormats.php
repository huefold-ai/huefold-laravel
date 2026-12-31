<?php

namespace HueFold\Laravel\Resources;

/** Your own story formats: list them, and move them between workspaces. */
class StoryFormats extends Resource
{
    public function list(): array
    {
        return $this->client->data('GET', '/stories/formats');
    }

    /** One of your own formats, whole, with its sample outline. */
    public function export(string $formatId): array
    {
        return $this->client->data('GET', '/stories/formats/'.self::id($formatId).'/file');
    }

    /**
     * Take in a format as export() returns it. It is normalized — layers lose
     * editor state and inline pictures, seller words are cleaned — and the
     * changes come back as `issues`.
     */
    public function import(array $params): array
    {
        return $this->client->data('POST', '/stories/formats', body: $params);
    }

    /** A listed format keeps selling the copy it was approved with. */
    public function delete(string $formatId): array
    {
        return $this->client->data('DELETE', '/stories/formats/'.self::id($formatId));
    }
}
