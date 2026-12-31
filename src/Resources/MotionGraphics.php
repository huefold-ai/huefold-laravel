<?php

namespace HueFold\Laravel\Resources;

/**
 * Motion graphics: titles, lower thirds and animated marks, kept as recipes
 * rather than video.
 *
 * options() is the source of truth for the parts a recipe may use, the fonts
 * and their weights, the icons, and the limits and units. A saved recipe is
 * normalized on the way in: values are clamped and unknown parts dropped.
 *
 * An id is `builtin:<key>`, `mog_…` (one of yours) or `mkt_…` (a marketplace
 * listing you own, or a free one).
 */
class MotionGraphics extends Resource
{
    /** The built-ins with their recipes, the categories, shapes, fonts, icons, limits and units. */
    public function options(): array
    {
        return $this->client->data('GET', '/motion-graphics/options');
    }

    /** Your saved motion graphics. */
    public function list(): array
    {
        return $this->client->data('GET', '/motion-graphics');
    }

    /**
     * One recipe: a built-in, one of yours, or a marketplace listing you own.
     * A listing you have not bought answers 402.
     *
     * The id goes in the query, so this is `/motion-graphics/recipe`, not
     * `/motion-graphics/{id}`.
     */
    public function get(string $graphicId): array
    {
        return $this->client->data('GET', '/motion-graphics/recipe', ['graphic_id' => $graphicId]);
    }

    public function create(array $params): array
    {
        return $this->client->data('POST', '/motion-graphics', body: $params);
    }

    /** A graphic on the marketplace is frozen; save a copy to change it. */
    public function update(string $graphicId, array $params): array
    {
        return $this->client->data('PUT', '/motion-graphics/'.self::id($graphicId), body: $params);
    }

    public function delete(string $graphicId): array
    {
        return $this->client->data('DELETE', '/motion-graphics/'.self::id($graphicId));
    }

    /** Approved graphics as cards with a sampled demo, never their recipes. */
    public function marketplace(array $params = []): array
    {
        return $this->client->data('GET', '/motion-graphics/marketplace', $params);
    }

    /**
     * Spends AI credits, and only when a usable graphic comes back. This
     * returns recipes, not video.
     */
    public function generate(array $params): array
    {
        return $this->client->data('POST', '/motion-graphics/generate', body: $params);
    }

    /**
     * Put a graphic on a design as ordinary text, shape and icon layers with
     * their motion, tied together exactly as the editor places it. Open
     * editors see it live. The reply carries the `group_id` that set() takes.
     */
    public function place(string $designId, array $params = []): array
    {
        return $this->client->data('POST', '/designs/'.self::id($designId).'/motion-graphics', body: $params);
    }

    /** Change the words or colours of a graphic already on a design. */
    public function set(string $designId, string $groupId, array $values): array
    {
        return $this->client->data('PUT', '/designs/'.self::id($designId).'/motion-graphics/'.self::id($groupId), body: ['values' => $values]);
    }

    /**
     * Offer a graphic for sale, under personal, commercial and extended
     * licences. Leaving the commercial price out makes it three times the
     * personal one, and the extended eight times. The listing goes to review,
     * and buyers get the recipe only once they have bought it.
     */
    public function sell(string $graphicId, array $listing): array
    {
        return $this->client->data('POST', '/motion-graphics/'.self::id($graphicId).'/listing', body: $listing);
    }
}
