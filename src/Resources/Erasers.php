<?php

namespace HueFold\Laravel\Resources;

/** Magic Eraser: take something out of a photo and repaint behind it. */
class Erasers extends RecipeStudio
{
    protected function base(): string
    {
        return 'erasers';
    }

    /** Free: the areas this eraser would erase, and the subject to keep out of them. */
    public function find(array $params): array
    {
        return $this->client->data('POST', '/erasers/find', body: $params);
    }

    /** Spends AI credits. Returns the repainted area to blend back inside your marks. */
    public function erase(array $params): array
    {
        return $this->client->data('POST', '/erasers/erase', body: $params);
    }
}
