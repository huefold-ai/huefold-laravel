<?php

namespace HueFold\Laravel;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * "Connect with HueFold": your users sign in to HueFold and let your app work in their own
 * account (OAuth 2.1, authorization code with PKCE). Register your app in HueFold under
 * Settings → Developers → Apps, then set HUEFOLD_CLIENT_ID and HUEFOLD_REDIRECT_URI
 * (and HUEFOLD_CLIENT_SECRET when your app has a secret).
 *
 *   Route::get('/huefold/connect', fn (Request $r, Connect $c) => $c->redirect($r));
 *   Route::get('/huefold/callback', function (Request $r, Connect $c) {
 *       $r->user()->update(['huefold_token' => $c->callback($r)->toArray()]);
 *       return redirect('/dashboard');
 *   });
 */
class Connect
{
    private const SESSION = 'huefold.connect';

    /** Send the person to HueFold. $scopes narrows what you ask for (default: config huefold.connect.scopes). */
    public function redirect(Request $request, ?array $scopes = null): RedirectResponse
    {
        $verifier = Str::random(64);
        $state = Str::random(40);
        $request->session()->put(self::SESSION, ['state' => $state, 'verifier' => $verifier]);

        return new RedirectResponse($this->issuer().'/oauth/authorize?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->redirectUri(),
            'scope' => implode(' ', $scopes ?? (array) config('huefold.connect.scopes', [])),
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'resource' => $this->resource(),
        ]));
    }

    /**
     * Finish the sign-in on your redirect address. Checks that the answer belongs to the
     * request this browser started (state) and comes from HueFold (iss), then swaps the code
     * for tokens. A person who pressed Cancel arrives here as `access_denied`.
     */
    public function callback(Request $request): Token
    {
        $pending = (array) $request->session()->pull(self::SESSION, []);
        $state = (string) $request->query('state', '');
        if (($pending['state'] ?? '') === '' || ! hash_equals((string) $pending['state'], $state)) {
            throw new HueFoldException('This sign-in did not start in this browser. Start again.', 0, 'state_mismatch');
        }
        if ((string) $request->query('iss', '') !== $this->issuer()) {
            throw new HueFoldException('This answer did not come from HueFold.', 0, 'issuer_mismatch');
        }
        if ($request->query('error')) {
            throw new HueFoldException((string) $request->query('error_description', 'HueFold did not connect the account.'), 0, (string) $request->query('error'));
        }

        return $this->token([
            'grant_type' => 'authorization_code',
            'code' => (string) $request->query('code', ''),
            'redirect_uri' => $this->redirectUri(),
            'code_verifier' => (string) ($pending['verifier'] ?? ''),
        ]);
    }

    /**
     * A new access token. HueFold replaces the refresh token on every use: save the Token this
     * returns in place of the old one, or the connection ends at the next refresh.
     */
    public function refresh(string $refreshToken): Token
    {
        return $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken], $refreshToken);
    }

    /**
     * End the connection (the person can also end it in HueFold, under Connected apps).
     * Throws when HueFold did not confirm it, so a connection is never taken for ended when it is not.
     */
    public function revoke(string $token): void
    {
        try {
            $response = Http::asForm()->timeout($this->timeout())->post($this->issuer().'/oauth/revoke', ['token' => $token]);
        } catch (ConnectionException $exception) {
            throw new HueFoldException('HueFold could not be reached: '.$exception->getMessage(), 0, 'network_error');
        }
        if ($response->failed()) {
            throw new HueFoldException('HueFold did not end the connection (HTTP '.$response->status().'). Try again.', $response->status(), 'revoke_failed');
        }
    }

    /** HueFold's tools for one connected person. */
    public function mcp(string $accessToken): Mcp
    {
        return new Mcp($this->resource(), $accessToken, $this->timeout());
    }

    private function token(array $form, ?string $keptRefresh = null): Token
    {
        $secret = (string) config('huefold.connect.client_secret', '');
        try {
            $response = Http::asForm()->acceptJson()->timeout($this->timeout())->post($this->issuer().'/oauth/token',
                $form + ['client_id' => $this->clientId(), 'resource' => $this->resource()] + ($secret !== '' ? ['client_secret' => $secret] : []));
        } catch (ConnectionException $exception) {
            throw new HueFoldException('HueFold could not be reached: '.$exception->getMessage(), 0, 'network_error');
        }
        $body = (array) $response->json();
        if ($response->failed() || ! is_string($body['access_token'] ?? null)) {
            throw new HueFoldException((string) ($body['error_description'] ?? 'HueFold answered HTTP '.$response->status().'.'), $response->status(), (string) ($body['error'] ?? 'http_error'));
        }

        return new Token(
            $body['access_token'],
            is_string($body['refresh_token'] ?? null) ? $body['refresh_token'] : $keptRefresh,
            time() + (int) ($body['expires_in'] ?? 0),
            array_values(array_filter(explode(' ', (string) ($body['scope'] ?? '')))),
        );
    }

    private function issuer(): string
    {
        return rtrim((string) config('huefold.connect.issuer', 'https://www.huefold.com'), '/');
    }

    private function resource(): string
    {
        return $this->issuer().'/mcp';
    }

    private function clientId(): string
    {
        $id = (string) config('huefold.connect.client_id', '');
        if ($id === '') {
            throw new HueFoldException('Set HUEFOLD_CLIENT_ID (your app\'s client ID from Settings → Developers → Apps).', 0, 'missing_client_id');
        }

        return $id;
    }

    private function redirectUri(): string
    {
        $uri = (string) config('huefold.connect.redirect_uri', '');
        if ($uri === '') {
            throw new HueFoldException('Set HUEFOLD_REDIRECT_URI to one of the redirect addresses you registered for your app.', 0, 'missing_redirect_uri');
        }

        return $uri;
    }

    private function timeout(): int
    {
        return (int) config('huefold.timeout', 30);
    }
}
