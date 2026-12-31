<?php

namespace HueFold\Laravel\Resources;

use HueFold\Laravel\HueFoldException;

/**
 * Video clips on a design's timeline, stored at `timeline.clips` in the
 * document. Read them with `designs()->get($id, includeDocument: true)`.
 */
class Video extends DocumentPart
{
    /** The clips in a design you have already fetched with its document. */
    public function clipsIn(array $design): array
    {
        $clips = $design['document']['timeline']['clips'] ?? null;

        return is_array($clips) ? array_values(array_filter($clips, 'is_array')) : [];
    }

    /** Fetch the design with its document and return just its clips. */
    public function clips(string $designId): array
    {
        return $this->clipsIn($this->client->data('GET', '/designs/'.self::id($designId), ['include_document' => true]));
    }

    public function add(string $designId, array $clip, ?int $baseRevision = null): array
    {
        return $this->send($designId, [[
            'type' => 'timeline.clip.create',
            'target_id' => (string) ($clip['id'] ?? ''),
            'payload' => ['clip' => $clip],
        ]], $baseRevision);
    }

    public function update(string $designId, string $clipId, array $changes, ?int $baseRevision = null): array
    {
        return $this->send($designId, [[
            'type' => 'timeline.clip.update',
            'target_id' => $clipId,
            'payload' => ['changes' => $changes],
        ]], $baseRevision);
    }

    /** Trim a clip to a window of its source. Pass null for an end to leave it alone. */
    public function trim(string $designId, string $clipId, ?float $start = null, ?float $end = null, ?int $baseRevision = null): array
    {
        $changes = [];
        if ($start !== null) {
            $changes['trimStart'] = $start;
        }
        if ($end !== null) {
            $changes['trimEnd'] = $end;
        }

        return $this->update($designId, $clipId, $changes, $baseRevision);
    }

    /** 1 is normal speed, 2 twice as fast. The field is `playbackRate`, never `speed`. */
    public function speed(string $designId, string $clipId, float $playbackRate, ?int $baseRevision = null): array
    {
        return $this->update($designId, $clipId, ['playbackRate' => $playbackRate], $baseRevision);
    }

    /** Set a clip's loudness, mute it, or both. */
    public function volume(string $designId, string $clipId, ?float $volume = null, ?bool $muted = null, ?int $baseRevision = null): array
    {
        $changes = [];
        if ($volume !== null) {
            $changes['volume'] = $volume;
        }
        if ($muted !== null) {
            $changes['muted'] = $muted;
        }

        return $this->update($designId, $clipId, $changes, $baseRevision);
    }

    /** @param list<string> $orderedIds */
    public function reorder(string $designId, array $orderedIds, ?int $baseRevision = null): array
    {
        return $this->send($designId, [[
            'type' => 'timeline.clip.reorder',
            'payload' => ['ordered_ids' => array_values($orderedIds)],
        ]], $baseRevision);
    }

    public function remove(string $designId, string $clipId, ?int $baseRevision = null): array
    {
        return $this->send($designId, [['type' => 'timeline.clip.delete', 'target_id' => $clipId]], $baseRevision);
    }

    /**
     * Cut one clip into two at a point on the timeline, in one batch: the
     * original keeps the head and $newClipId is the tail.
     *
     * You pass the whole clip because the split is worked out from its own
     * times, and reading it back first would race anyone editing the design.
     */
    public function split(string $designId, array $clip, float $atSeconds, string $newClipId, ?int $baseRevision = null): array
    {
        $id = (string) ($clip['id'] ?? '');
        $start = (float) ($clip['startTime'] ?? 0);
        $end = (float) ($clip['endTime'] ?? $atSeconds);
        if ($atSeconds <= $start || $atSeconds >= $end) {
            throw new HueFoldException(
                'Cannot split clip '.$id.' at '.$atSeconds.'s: it runs from '.$start.'s to '.$end.'s.',
                422, 'split_outside_clip', ['clip_id' => $id, 'at' => $atSeconds],
            );
        }
        $trimStart = (float) ($clip['trimStart'] ?? 0);

        return $this->send($designId, [
            [
                'type' => 'timeline.clip.update',
                'target_id' => $id,
                'payload' => ['changes' => ['endTime' => $atSeconds, 'trimEnd' => (float) ($clip['trimEnd'] ?? 0) + ($end - $atSeconds)]],
            ],
            [
                'type' => 'timeline.clip.create',
                'target_id' => $newClipId,
                'payload' => ['clip' => array_replace($clip, [
                    'id' => $newClipId,
                    'startTime' => $atSeconds,
                    'endTime' => $end,
                    'trimStart' => $trimStart + ($atSeconds - $start),
                ])],
            ],
        ], $baseRevision);
    }
}
