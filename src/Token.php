<?php

namespace HueFold\Laravel;

/**
 * What HueFold gives your app when a person connects: keep it with that person, encrypted
 * (for example a model attribute cast as `encrypted:array` holding toArray()).
 */
final class Token
{
    /** @param list<string> $scopes */
    public function __construct(
        public readonly string $accessToken,
        public readonly ?string $refreshToken,
        public readonly int $expiresAt,
        public readonly array $scopes,
    ) {
    }

    /** True a minute early, so a call does not start with a token about to end. */
    public function expired(): bool
    {
        return time() >= $this->expiresAt - 60;
    }

    /** @return array{access_token: string, refresh_token: ?string, expires_at: int, scopes: list<string>} */
    public function toArray(): array
    {
        return ['access_token' => $this->accessToken, 'refresh_token' => $this->refreshToken, 'expires_at' => $this->expiresAt, 'scopes' => $this->scopes];
    }

    public static function fromArray(array $data): self
    {
        return new self((string) ($data['access_token'] ?? ''), isset($data['refresh_token']) ? (string) $data['refresh_token'] : null,
            (int) ($data['expires_at'] ?? 0), array_values(array_filter((array) ($data['scopes'] ?? []), 'is_string')));
    }
}
