<?php

namespace HueFold\Laravel\Resources;

class BrandKits extends Resource
{
    /** @param array{limit?: int, cursor?: string} $query */
    public function list(array $query = []): array
    {
        return $this->client->page('/brand-kits', $query);
    }

    public function get(string $id): array
    {
        return $this->client->data('GET', '/brand-kits/'.self::id($id));
    }
}
