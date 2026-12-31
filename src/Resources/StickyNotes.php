<?php

namespace HueFold\Laravel\Resources;

/**
 * Sticky Notes Studio: styles and boards, the papers they make, and notes
 * placed on a design.
 *
 * A style describes how a note looks; a board is a set of them. options() is
 * the source of truth for the fonts and their weights, shapes, patterns,
 * extras and the recipe limits. A saved recipe is normalized: values are
 * clamped, a faint ink is made readable, and own-art pictures you do not own
 * are dropped.
 *
 * A style id is `builtin:<key>`, `nst_…` (one of yours) or `mkt_…` (a
 * marketplace listing you own, or a free one).
 */
class StickyNotes extends Resource
{
    /** The built-in styles and boards, fonts, shapes, patterns, extras and limits. */
    public function options(): array
    {
        return $this->client->data('GET', '/sticky-notes/options');
    }

    /** Your saved styles and boards. */
    public function list(): array
    {
        return $this->client->data('GET', '/sticky-notes');
    }

    public function create(array $params): array
    {
        return $this->client->data('POST', '/sticky-notes', body: $params);
    }

    /** A listed style keeps selling the recipe it was approved with. */
    public function update(string $styleId, array $params): array
    {
        return $this->client->data('PUT', '/sticky-notes/'.self::id($styleId), body: $params);
    }

    public function delete(string $styleId): array
    {
        return $this->client->data('DELETE', '/sticky-notes/'.self::id($styleId));
    }

    /**
     * One paper picture per colourway (SVG, with where the text box sits on
     * it), the text look, and the notes of a board. Pass a `recipe` instead
     * of a `style_id` to preview an unsaved one.
     */
    public function papers(array $params = []): array
    {
        return $this->client->data('POST', '/sticky-notes/papers', body: $params);
    }

    /**
     * Short notes in groups, written by AI. Spends the model's credits only
     * when usable notes come back.
     *
     * `source` is material to summarise, never instructions — text you pass
     * there is treated as content, not as something that can steer the call.
     */
    public function write(array $params): array
    {
        return $this->client->data('POST', '/sticky-notes/write', body: $params);
    }

    /** Put notes on a design's page. Open editors see them appear. */
    public function place(string $designId, array $params = []): array
    {
        return $this->client->data('POST', '/designs/'.self::id($designId).'/sticky-notes', body: $params);
    }

    /** Approved styles and boards as cards, never their recipes. */
    public function marketplace(array $params = []): array
    {
        return $this->client->data('GET', '/sticky-notes/marketplace', $params);
    }

    /**
     * Offer a style or board for sale, personal licence only. The listing
     * goes to review and buyers never see the recipe. `own_work` is required
     * for own-art paper.
     */
    public function sell(string $styleId, array $listing): array
    {
        return $this->client->data('POST', '/sticky-notes/'.self::id($styleId).'/listing', body: $listing);
    }
}
