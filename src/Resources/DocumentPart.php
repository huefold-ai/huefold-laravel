<?php

namespace HueFold\Laravel\Resources;

/**
 * Parts of a design document that are edited through the design's operations
 * endpoint — clips and audio tracks.
 *
 * There is no `video` or `audio` endpoint. Both go through the same
 * collaboration log the editors write to, so anyone with the design open sees
 * the change live.
 */
abstract class DocumentPart extends Resource
{
    /** @param list<array{type: string, target_id?: string, payload?: array}> $operations */
    protected function send(string $designId, array $operations, ?int $baseRevision = null): array
    {
        return $this->client->data('POST', '/designs/'.self::id($designId).'/operations',
            body: ['operations' => $operations] + ($baseRevision === null ? [] : ['base_revision' => $baseRevision]));
    }
}
