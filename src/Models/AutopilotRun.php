<?php

namespace HueFold\Laravel\Models;

use Closure;
use HueFold\Laravel\HueFoldException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;

/** One press of "Write" or "Make picture": what was asked, HueFold's answer and what it cost. */
class AutopilotRun extends Model
{
    use HasUuids;

    protected $table = 'huefold_autopilot_runs';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['request' => 'array', 'answer' => 'array', 'credits_used' => 'integer'];
    }

    /** 'text' or 'picture' */
    public function kind(): string
    {
        return $this->request['kind'] ?? 'text';
    }

    /**
     * HueFold did not answer in time, but is still working: the page asks again with the same key.
     * False when that has gone on for five minutes.
     */
    public function keepWaiting(): bool
    {
        if ($this->status !== 'processing') {
            return $this->update(['status' => 'processing', 'error' => null]);
        }

        return $this->updated_at === null || $this->updated_at->gte(now()->subMinutes(5));
    }

    /**
     * The run for this person's key, made when it is new. `$request` is only worked out for a new one.
     * `wasRecentlyCreated` says which it was.
     *
     * @param  Closure(): array<string, mixed>  $request
     */
    public static function begin(string $article, string $kind, string $userId, string $key, Closure $request, bool $limited = true): self
    {
        $mine = ['user_id' => $userId, 'client_key' => $key];
        $run = self::query()->where($mine)->first();
        if ($run === null) {
            $request = [...$request(), 'kind' => $kind];
            $limit = config('huefold.autopilot.daily_runs', 100);
            if ($limited && $limit !== null && self::query()->where('user_id', $userId)->where('created_at', '>=', now()->subDay())->count() >= (int) $limit) {
                throw new HueFoldException("You have used Autopilot {$limit} times in 24 hours, which is this site's limit.", 429, 'daily_limit');
            }
            try {
                return self::query()->create([...$mine, 'article' => $article, 'status' => 'processing', 'request' => $request]);
            } catch (UniqueConstraintViolationException) {
                $run = self::query()->where($mine)->firstOrFail();
            }
        }
        if ($run->article !== $article || $run->kind() !== $kind) {
            throw new HueFoldException('This key was used for something else. Reload the page and try again.', 422, 'key_reused');
        }

        return $run;
    }
}
