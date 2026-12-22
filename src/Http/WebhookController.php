<?php

namespace HueFold\Laravel\Http;

use HueFold\Laravel\Events\PostChanged;
use HueFold\Laravel\Models\HueFoldPost;
use HueFold\Laravel\Signature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Applies a HueFold delivery: post.published, post.updated, post.unpublished.
 * Signed with the site secret; applied only when its sequence is newer than
 * the post's, so a late retry never puts an older version back.
 */
class WebhookController
{
    public function __invoke(Request $request): JsonResponse
    {
        $body = (string) $request->getContent();
        if (! Signature::verify((string) config('huefold.site_secret'), $body, $request->header('HueFold-Signature'), (int) config('huefold.tolerance_seconds', 300))) {
            return response()->json(['error' => 'bad_signature'], 401);
        }
        $event = json_decode($body, true);
        $post = is_array($event) ? ($event['post'] ?? null) : null;
        $type = (string) ($event['type'] ?? '');
        if (! is_array($post) || ! in_array($type, ['post.published', 'post.updated', 'post.unpublished'], true) || empty($post['id'])) {
            return response()->json(['ok' => true, 'ignored' => true]);
        }
        $sequence = (int) ($event['sequence'] ?? 0);

        $applied = DB::transaction(function () use ($post, $type, $sequence) {
            $record = HueFoldPost::query()->where('remote_id', $post['id'])->lockForUpdate()->first() ?? new HueFoldPost(['remote_id' => $post['id']]);
            if ($record->exists && (int) $record->sequence >= $sequence) {
                return null; // already have this one or a newer one
            }
            if ($type === 'post.unpublished') {
                if (! $record->exists) {
                    return null;
                }
                $record->fill(['status' => 'unpublished', 'unpublished_at' => now(), 'sequence' => $sequence])->save();

                return $record;
            }
            $record->fill([
                'slug' => (string) $post['slug'],
                'status' => 'live',
                'version' => (int) ($post['version'] ?? 1),
                'title' => (string) ($post['title'] ?? ''),
                'seo_title' => (string) ($post['seo_title'] ?? ''),
                'seo_description' => (string) ($post['seo_description'] ?? ''),
                'canonical_url' => (string) ($post['canonical_url'] ?? ''),
                'html' => (string) ($post['html'] ?? ''),
                'text' => (string) ($post['text'] ?? ''),
                'images' => (array) ($post['images'] ?? []),
                'json_ld' => (array) ($post['json_ld'] ?? []),
                'published_at' => $post['published_at'] ?? now(),
                'unpublished_at' => null,
                'sequence' => $sequence,
            ])->save();

            return $record;
        });

        if ($applied) {
            event(new PostChanged($applied, $type));
        }

        return response()->json(['ok' => true, 'applied' => (bool) $applied]);
    }
}
