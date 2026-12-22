<?php

namespace HueFold\Laravel\Resources;

use Illuminate\Support\Str;

/** AI generation. `generate` spends the AI credits of the key's workspace; `estimate` spends nothing. */
class Ai extends Resource
{
    /** The models this key may use, with what a run costs. */
    public function models(string $mode = 'text'): array
    {
        return $this->client->data('GET', '/ai/models', ['mode' => $mode]);
    }

    /** What a generation would cost, without spending anything. */
    public function estimate(array $request): array
    {
        return $this->client->data('POST', '/ai/quotes', body: $request);
    }

    /**
     * Run a generation. An idempotency key is made when you pass none, so a retried call
     * never pays twice; pass your own to make a retry from your side safe too.
     */
    public function generate(array $request, ?string $idempotencyKey = null): array
    {
        return $this->client->data('POST', '/ai/generations', body: $request, idempotencyKey: $idempotencyKey ?? (string) Str::uuid());
    }

    public function get(string $id): array
    {
        return $this->client->data('GET', '/ai/generations/'.self::id($id));
    }

    public function wait(string $id, int $timeoutSeconds = 300, float $intervalSeconds = 2.0): array
    {
        return $this->waitFor($id, $timeoutSeconds, $intervalSeconds);
    }
}
