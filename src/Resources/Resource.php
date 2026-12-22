<?php

namespace HueFold\Laravel\Resources;

use HueFold\Laravel\Client;
use HueFold\Laravel\HueFoldException;

abstract class Resource
{
    public function __construct(protected readonly Client $client)
    {
    }

    protected static function id(string $id): string
    {
        return rawurlencode($id);
    }

    /**
     * Ask /jobs/{id} until a background job (an export, an AI generation) is done, then give
     * back the finished export or generation. A job that failed throws `job_failed`.
     *
     * Reading a job needs the `jobs:read` permission on the API key, besides the permission
     * that started the job.
     */
    protected function waitFor(string $id, int $timeoutSeconds, float $intervalSeconds): array
    {
        $until = microtime(true) + $timeoutSeconds;
        for (;;) {
            try {
                $job = $this->client->data('GET', '/jobs/'.self::id($id));
            } catch (HueFoldException $refused) {
                if ($refused->errorCode !== 'insufficient_scope') {
                    throw $refused;
                }
                throw new HueFoldException('wait() reads the job, which needs the jobs:read permission on your API key. Add it to the key, or ask for '.$id.' yourself with get().', $refused->status, 'insufficient_scope', $refused->details);
            }
            if (! empty($job['done'])) {
                if (empty($job['succeeded'])) {
                    throw new HueFoldException((string) ($job['resource']['error'] ?? 'The job ended '.($job['status'] ?? 'without a result').'.'), 422, 'job_failed', ['job' => $job]);
                }

                return (array) ($job['resource'] ?? []);
            }
            if (microtime(true) >= $until) {
                throw new HueFoldException('HueFold did not finish in '.$timeoutSeconds.' seconds. Ask again later with the id '.$id.'.', 0, 'wait_timeout', ['job' => $job]);
            }
            usleep((int) max(0, $intervalSeconds * 1_000_000));
        }
    }
}
