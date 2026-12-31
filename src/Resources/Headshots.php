<?php

namespace HueFold\Laravel\Resources;

/** Headshot Studio: a professional portrait from an ordinary photo. */
class Headshots extends RecipeStudio
{
    protected function base(): string
    {
        return 'headshots';
    }

    /** Free: whether this photo will work, before you spend anything. */
    public function check(array $params): array
    {
        return $this->client->data('POST', '/headshots/check', body: $params);
    }

    /** Spends AI credits: make the headshot. */
    public function look(array $params): array
    {
        return $this->client->data('POST', '/headshots/look', body: $params);
    }

    /** Keep a result you were shown. */
    public function keep(array $params): array
    {
        return $this->client->data('POST', '/headshots/keep', body: $params);
    }
}
