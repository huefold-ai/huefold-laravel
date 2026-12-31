<?php

namespace HueFold\Laravel\Resources;

/**
 * PDF Studio: render a design as a real PDF, run the PDF tools over files you
 * already have, and open a PDF back up as an editable design.
 *
 * options() lists the papers, print presets, page-number styles and limits
 * for a spec, and the tools you may run — the tool list is not fixed, because
 * Ream tools come from a registry and each sits behind its own switch and
 * plan.
 */
class Pdfs extends Resource
{
    /** Papers, print presets, page-number styles, languages, limits and the tools you can run. */
    public function options(): array
    {
        return $this->client->data('GET', '/pdfs/options');
    }

    public function list(array $params = []): array
    {
        return $this->client->data('GET', '/pdfs', $params);
    }

    /** One PDF, with a `download_url` good for 15 minutes. */
    public function get(string $pdfId): array
    {
        return $this->client->data('GET', '/pdfs/'.self::id($pdfId));
    }

    /**
     * Draw a design as a real PDF — selectable text, embedded fonts, working
     * links — keep it among your PDFs and return it with a `download_url`.
     *
     * Leave `spec` out to use the design's own, or one made from its page shape.
     */
    public function render(array $params): array
    {
        return $this->client->data('POST', '/pdfs', body: $params);
    }

    /**
     * Run a PDF tool. `merge` takes two or more ids, the others one; a Ream
     * tool takes what its registry entry says, and its options go in by key.
     *
     * New PDFs come back in `data`, answers in `report`, and a file that is
     * only ever downloaded as `file.base64`.
     */
    public function tool(string $tool, array $params): array
    {
        return $this->client->data('POST', '/pdfs/tools/'.self::id($tool), body: $params);
    }

    /**
     * Make a new editable design from pages of one of your PDFs, each page
     * keeping the original underneath. The PDF itself is not changed.
     */
    public function open(string $pdfId, array $params = []): array
    {
        return $this->client->data('POST', '/pdfs/'.self::id($pdfId).'/open', body: $params);
    }

    public function delete(string $pdfId): array
    {
        return $this->client->data('DELETE', '/pdfs/'.self::id($pdfId));
    }

    public function marketplace(array $params = []): array
    {
        return $this->client->data('GET', '/pdfs/marketplace', $params);
    }
}
