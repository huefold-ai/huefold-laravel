<?php

namespace HueFold\Laravel\Resources;

/**
 * A design's soundtrack, stored as `audioTracks` in the document. Seconds for
 * every time and fade; volume is 0–1 and pan −1 (left) to 1 (right).
 */
class Audio extends DocumentPart
{
    private const COLLECTION = 'audioTracks';

    /** The tracks in a design you have already fetched with its document. */
    public function tracksIn(array $design): array
    {
        $tracks = $design['document']['audioTracks'] ?? null;

        return is_array($tracks) ? array_values(array_filter($tracks, 'is_array')) : [];
    }

    /** Fetch the design with its document and return just its audio tracks. */
    public function tracks(string $designId): array
    {
        return $this->tracksIn($this->client->data('GET', '/designs/'.self::id($designId), ['include_document' => true]));
    }

    /** Add a track, or replace one that already has this id. */
    public function add(string $designId, array $track, ?int $baseRevision = null): array
    {
        return $this->send($designId, [[
            'type' => 'collection.item.create',
            'payload' => ['collection' => self::COLLECTION, 'item' => $track],
        ]], $baseRevision);
    }

    public function update(string $designId, string $trackId, array $changes, ?int $baseRevision = null): array
    {
        return $this->send($designId, [[
            'type' => 'collection.item.update',
            'payload' => ['collection' => self::COLLECTION, 'id' => $trackId, 'changes' => $changes],
        ]], $baseRevision);
    }

    /** Set a track's loudness, mute it, or both. */
    public function volume(string $designId, string $trackId, ?float $volume = null, ?bool $muted = null, ?int $baseRevision = null): array
    {
        $changes = [];
        if ($volume !== null) {
            $changes['volume'] = $volume;
        }
        if ($muted !== null) {
            $changes['muted'] = $muted;
        }

        return $this->update($designId, $trackId, $changes, $baseRevision);
    }

    /** Fade a track in, out, or both, in seconds. */
    public function fade(string $designId, string $trackId, ?float $in = null, ?float $out = null, ?int $baseRevision = null): array
    {
        $changes = [];
        if ($in !== null) {
            $changes['fadeInDuration'] = $in;
        }
        if ($out !== null) {
            $changes['fadeOutDuration'] = $out;
        }

        return $this->update($designId, $trackId, $changes, $baseRevision);
    }

    /** @param list<string> $orderedIds */
    public function reorder(string $designId, array $orderedIds, ?int $baseRevision = null): array
    {
        return $this->send($designId, [[
            'type' => 'collection.reorder',
            'payload' => ['collection' => self::COLLECTION, 'ordered_ids' => array_values($orderedIds)],
        ]], $baseRevision);
    }

    public function remove(string $designId, string $trackId, ?int $baseRevision = null): array
    {
        return $this->send($designId, [[
            'type' => 'collection.item.delete',
            'payload' => ['collection' => self::COLLECTION, 'id' => $trackId],
        ]], $baseRevision);
    }
}
