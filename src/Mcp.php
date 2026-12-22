<?php

namespace HueFold\Laravel;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * HueFold's tools for one connected person (Connect::mcp): the same tools HueFold offers
 * in ChatGPT, called from your server with that person's access token.
 *
 *   $design = $connect->mcp($token->accessToken)->call('create_design', ['title' => 'Summer sale']);
 */
class Mcp
{
    private int $id = 0;

    public function __construct(private readonly string $url, private readonly string $accessToken, private readonly int $timeout = 30)
    {
    }

    /** @return list<array{name: string, title?: string, description?: string, inputSchema?: array}> the tools this connection may use */
    public function tools(): array
    {
        return array_values((array) ($this->rpc('tools/list')['tools'] ?? []));
    }

    /**
     * Run one tool and get its result. A refusal (no scope, not enough AI credits, a bad
     * argument) throws a HueFoldException whose errorCode is HueFold's code.
     */
    public function call(string $tool, array $arguments = []): array
    {
        $result = $this->rpc('tools/call', ['name' => $tool, 'arguments' => (object) $arguments]);
        if (! empty($result['isError'])) {
            $error = (array) ($result['structuredContent']['error'] ?? []);

            throw new HueFoldException((string) ($result['content'][0]['text'] ?? 'HueFold could not do that.'), 0,
                is_string($error['code'] ?? null) ? $error['code'] : 'tool_error', $error);
        }

        return (array) ($result['structuredContent'] ?? []);
    }

    private function rpc(string $method, array $params = []): array
    {
        try {
            $response = Http::withToken($this->accessToken)->acceptJson()->timeout($this->timeout)
                ->post($this->url, ['jsonrpc' => '2.0', 'id' => ++$this->id, 'method' => $method] + ($params === [] ? [] : ['params' => $params]));
        } catch (ConnectionException $exception) {
            throw new HueFoldException('HueFold could not be reached: '.$exception->getMessage(), 0, 'network_error');
        }
        if ($response->status() === 401) {
            // The access token ended: refresh it (Connect::refresh) and try again, or ask the person to connect again.
            throw new HueFoldException('The HueFold connection has ended or its access token ran out.', 401, 'invalid_token');
        }
        $body = (array) $response->json();
        if ($response->failed() || isset($body['error'])) {
            throw new HueFoldException((string) ($body['error']['message'] ?? 'HueFold answered HTTP '.$response->status().'.'), $response->status(),
                $response->status() === 429 ? 'rate_limited' : 'mcp_error', ['retry_after' => (int) $response->header('Retry-After')]);
        }

        return (array) ($body['result'] ?? []);
    }
}
