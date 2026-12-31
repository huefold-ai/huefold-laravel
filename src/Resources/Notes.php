<?php

namespace HueFold\Laravel\Resources;

/** Margin Notes: short notes, kept in notebooks. */
class Notes extends Resource
{
    public function list(array $params = []): array
    {
        return $this->client->data('GET', '/notes', $params);
    }

    public function get(string $noteId): array
    {
        return $this->client->data('GET', '/notes/'.self::id($noteId));
    }

    public function create(array $params): array
    {
        return $this->client->data('POST', '/notes', body: $params);
    }

    /**
     * Change a note. It carries a revision, so send `expected_revision` to be
     * refused with 409 `revision_conflict` rather than overwrite someone.
     */
    public function update(string $noteId, array $params): array
    {
        return $this->client->data('PATCH', '/notes/'.self::id($noteId), body: $params);
    }
}
