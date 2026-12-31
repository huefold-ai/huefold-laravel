<?php

namespace HueFold\Laravel\Resources;

class Designs extends Resource
{
    /** @param array{limit?: int, cursor?: string, search?: string, type?: string, updated_since?: string} $query */
    public function list(array $query = []): array
    {
        return $this->client->page('/designs', $query);
    }

    /**
     * One design. With $includeDocument the reply carries the whole document —
     * pages, elements, `timeline.clips` and `audioTracks` — which is what the
     * video() and audio() resources read.
     */
    public function get(string $id, bool $includeDocument = false): array
    {
        return $this->client->data('GET', '/designs/'.self::id($id), $includeDocument ? ['include_document' => true] : []);
    }

    /** Every page and element with its id: read this before editing. */
    public function context(string $id): array
    {
        return $this->client->data('GET', '/designs/'.self::id($id).'/context');
    }

    /** @param array{title: string, description?: string, type?: string, width?: int, height?: int, background?: string} $design */
    public function create(array $design): array
    {
        return $this->client->data('POST', '/designs', body: $design);
    }

    /**
     * Edit in place through the collaboration log; people with the design open see it live.
     * Pass $baseRevision to be refused with `revision_conflict` if the design moved on.
     *
     * @param list<array{type: string, target_id?: string, payload?: array}> $operations
     */
    public function applyOperations(string $id, array $operations, ?int $baseRevision = null): array
    {
        return $this->client->data('POST', '/designs/'.self::id($id).'/operations',
            body: ['operations' => $operations] + ($baseRevision === null ? [] : ['base_revision' => $baseRevision]));
    }

    public function setText(string $id, string $elementId, string $text): array
    {
        return $this->applyOperations($id, [['type' => 'text.replace', 'target_id' => $elementId, 'payload' => ['text' => $text]]]);
    }

    /** Point an image or video element at a new address. */
    public function setMedia(string $id, string $elementId, string $url): array
    {
        return $this->applyOperations($id, [['type' => 'media.replace', 'target_id' => $elementId, 'payload' => ['url' => $url]]]);
    }

    public function delete(string $id): array
    {
        return $this->client->data('DELETE', '/designs/'.self::id($id));
    }
}
