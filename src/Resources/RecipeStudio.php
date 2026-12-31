<?php

namespace HueFold\Laravel\Resources;

/**
 * A photo studio whose saved item is a named recipe you can create and change:
 * the erasers, fills, headshot looks and detectors.
 */
abstract class RecipeStudio extends PhotoStudio
{
    /** Save a recipe. It is normalized, and the issues found come back with it. */
    public function create(array $params): array
    {
        return $this->client->data('POST', '/'.$this->base(), body: $params);
    }

    /** Change a saved recipe. A listed one keeps selling the approved copy. */
    public function update(string $id, array $params): array
    {
        return $this->client->data('PUT', '/'.$this->base().'/'.self::id($id), body: $params);
    }
}
