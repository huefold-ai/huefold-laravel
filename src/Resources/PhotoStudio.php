<?php

namespace HueFold\Laravel\Resources;

/**
 * What every photo studio shares: its options, your saved recipes, the
 * marketplace, and selling one. Only the runs differ.
 *
 * A studio's `options()` is the source of truth for what a run accepts —
 * which engines exist, how an area must be prepared, and the recipe limits.
 * Runs that spend AI credits cost the same as the same action in the editor.
 */
abstract class PhotoStudio extends Resource
{
    /** The REST prefix, e.g. `erasers`. */
    abstract protected function base(): string;

    /** Engines, limits and built-ins. Read this before building a recipe. */
    public function options(): array
    {
        return $this->client->data('GET', '/'.$this->base().'/options');
    }

    /** Your saved recipes. `proven` means it has run successfully as it stands. */
    public function list(): array
    {
        return $this->client->data('GET', '/'.$this->base());
    }

    /** Approved recipes as cards. Buyers never see a recipe itself. */
    public function marketplace(array $params = []): array
    {
        return $this->client->data('GET', '/'.$this->base().'/marketplace', $params);
    }

    /** Offer a proven recipe for sale. It goes to review. */
    public function sell(string $id, array $listing): array
    {
        return $this->client->data('POST', '/'.$this->base().'/'.self::id($id).'/listing', body: $listing);
    }

    /** Delete one of your saved recipes. */
    public function delete(string $id): array
    {
        return $this->client->data('DELETE', '/'.$this->base().'/'.self::id($id));
    }
}
