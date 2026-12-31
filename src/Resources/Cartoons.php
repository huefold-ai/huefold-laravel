<?php

namespace HueFold\Laravel\Resources;

/** Cartoon Studio: a drawn version of a person, and poses of them. */
class Cartoons extends PhotoStudio
{
    protected function base(): string
    {
        return 'cartoons';
    }

    public function get(string $cartoonId): array
    {
        return $this->client->data('GET', '/cartoons/'.self::id($cartoonId));
    }

    public function create(array $params): array
    {
        return $this->client->data('POST', '/cartoons', body: $params);
    }

    /** Spends AI credits: draw this person as a cartoon. */
    public function cartoonify(array $params): array
    {
        return $this->client->data('POST', '/cartoons/cartoonify', body: $params);
    }

    /** Spends AI credits: the same character in another pose. */
    public function pose(array $params): array
    {
        return $this->client->data('POST', '/cartoons/pose', body: $params);
    }

    /** Spends AI credits: a straight-on view, the one other poses are built from. */
    public function front(array $params): array
    {
        return $this->client->data('POST', '/cartoons/front', body: $params);
    }
}
