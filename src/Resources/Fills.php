<?php

namespace HueFold\Laravel\Resources;

/** Magic Fill: put something into a photo, or extend one. */
class Fills extends RecipeStudio
{
    protected function base(): string
    {
        return 'fills';
    }

    /** Free: where the fill would go, and anything it needs you to answer first. */
    public function find(array $params): array
    {
        return $this->client->data('POST', '/fills/find', body: $params);
    }

    /** Spends AI credits. */
    public function run(array $params): array
    {
        return $this->client->data('POST', '/fills/run', body: $params);
    }
}
