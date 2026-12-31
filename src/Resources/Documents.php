<?php

namespace HueFold\Laravel\Resources;

/**
 * Long-form documents. A separate store from designs, with its own ids, so
 * they are not edited with design operations.
 */
class Documents extends Resource
{
    /** What a document may contain, and the limits on it. */
    public function options(): array
    {
        return $this->client->data('GET', '/documents/options');
    }

    public function list(array $params = []): array
    {
        return $this->client->data('GET', '/documents', $params);
    }

    public function get(string $documentId): array
    {
        return $this->client->data('GET', '/documents/'.self::id($documentId));
    }

    public function create(array $params): array
    {
        return $this->client->data('POST', '/documents', body: $params);
    }

    /** Fill a document's named slots, the way a template is filled. */
    public function fill(string $documentId, array $params): array
    {
        return $this->client->data('POST', '/documents/'.self::id($documentId).'/fill', body: $params);
    }

    /** Replace a document's body. */
    public function setBody(string $documentId, array $params): array
    {
        return $this->client->data('POST', '/documents/'.self::id($documentId).'/body', body: $params);
    }

    /** Spends AI credits: write a document from a brief. */
    public function generate(array $params): array
    {
        return $this->client->data('POST', '/documents/generate', body: $params);
    }

    public function marketplace(array $params = []): array
    {
        return $this->client->data('GET', '/documents/marketplace', $params);
    }

    /** Take your own copy of a marketplace document. */
    public function copyFromMarketplace(string $listingId, array $params = []): array
    {
        return $this->client->data('POST', '/documents/marketplace/'.self::id($listingId).'/copy', body: $params);
    }

    /** Offer a document for sale. It goes to review. */
    public function sell(string $documentId, array $listing): array
    {
        return $this->client->data('POST', '/documents/'.self::id($documentId).'/listing', body: $listing);
    }
}
