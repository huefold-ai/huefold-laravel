<?php

namespace HueFold\Laravel\Resources;

class Templates extends Resource
{
    /** @param array{limit?: int, cursor?: string, search?: string, type?: string, access?: string} $query */
    public function list(array $query = []): array
    {
        return $this->client->page('/templates', $query);
    }

    public function get(string $id): array
    {
        return $this->client->data('GET', '/templates/'.self::id($id));
    }

    /**
     * Make a design from a template, filling its slots (text, or an address for a picture).
     *
     * @param array{title?: string, slots?: array<string, string>} $fill
     */
    public function use(string $id, array $fill = []): array
    {
        return $this->client->data('POST', '/templates/'.self::id($id).'/use', body: $fill);
    }
}
