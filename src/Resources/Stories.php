<?php

namespace HueFold\Laravel\Resources;

/**
 * Story Studio: write an outline, build it into a design's pages, then make
 * its pictures, narration and music.
 *
 * The order is outline() (AI, paid) → edit the outline yourself → build()
 * (free) → media() (AI, paid). build() appends pages through the design's
 * operation log, so anyone with the design open sees them appear.
 *
 * A format id is `builtin:<key>`, `stf_…` (one of yours) or `mkt_…` (a
 * marketplace story you own, or a free one).
 */
class Stories extends Resource
{
    /** Your own story formats. */
    public function formats(): StoryFormats
    {
        return new StoryFormats($this->client);
    }

    /**
     * Kinds, sizes, beats, tones, languages and limits; the built-in formats
     * and the scene range each allows; and what the AI outline writer costs.
     */
    public function options(): array
    {
        return $this->client->data('GET', '/stories/options');
    }

    /**
     * Spends AI credits, and only when an outline comes back. The outline
     * follows the format's beats; edit it freely before build().
     */
    public function outline(array $params): array
    {
        return $this->client->data('POST', '/stories/outline', body: $params);
    }

    /**
     * Free. Each scene becomes a page in the format's layout for its beat,
     * appended to the design. Pictures stay placeholders until media() runs.
     */
    public function build(array $params): array
    {
        return $this->client->data('POST', '/stories/build', body: $params);
    }

    /** The story behind a design. */
    public function get(string $designId): array
    {
        return $this->client->data('GET', '/stories/designs/'.self::id($designId));
    }

    /**
     * Spends AI credits at each model's cost, and answers 202: the pictures,
     * narration and music land as each is ready.
     *
     * @param  list<string>  $kinds  Any of image, voiceover, music.
     */
    public function media(string $designId, array $kinds = [], bool $estimate = false): array
    {
        $body = $estimate ? ['estimate' => true] : [];
        if ($kinds !== []) {
            $body['kinds'] = array_values($kinds);
        }

        return $this->client->data('POST', '/stories/designs/'.self::id($designId).'/media', body: $body);
    }

    /** What a run of media() would cost, without spending anything. */
    public function estimateMedia(string $designId, array $kinds = []): array
    {
        return $this->media($designId, $kinds, estimate: true);
    }

    /**
     * Approved stories as cards — sample pictures, never the format itself.
     * Buy one the ordinary way, then use its `mkt_…` id as a format id.
     */
    public function marketplace(array $params = []): array
    {
        return $this->client->data('GET', '/stories/marketplace', $params);
    }

    /**
     * Offer a format for sale. It needs sample pages saved in the editor; the
     * listing pictures are rendered from those, and it goes to review.
     */
    public function sell(string $formatId, array $listing): array
    {
        return $this->client->data('POST', '/stories/formats/'.self::id($formatId).'/listing', body: $listing);
    }
}
