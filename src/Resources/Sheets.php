<?php

namespace HueFold\Laravel\Resources;

/** Spreadsheets. Cells are written in batches. */
class Sheets extends Resource
{
    public function list(array $params = []): array
    {
        return $this->client->data('GET', '/sheets', $params);
    }

    public function get(string $sheetId): array
    {
        return $this->client->data('GET', '/sheets/'.self::id($sheetId));
    }

    public function create(array $params): array
    {
        return $this->client->data('POST', '/sheets', body: $params);
    }

    /** Write cells. */
    public function setCells(string $sheetId, array $params): array
    {
        return $this->client->data('POST', '/sheets/'.self::id($sheetId).'/cells', body: $params);
    }
}
