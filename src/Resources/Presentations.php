<?php

namespace HueFold\Laravel\Resources;

/** Slide decks. */
class Presentations extends Resource
{
    public function create(array $params): array
    {
        return $this->client->data('POST', '/presentations', body: $params);
    }

    public function get(string $presentationId): array
    {
        return $this->client->data('GET', '/presentations/'.self::id($presentationId));
    }

    /** Speaker notes for a deck. */
    public function setNotes(string $presentationId, array $params): array
    {
        return $this->client->data('POST', '/presentations/'.self::id($presentationId).'/notes', body: $params);
    }
}
