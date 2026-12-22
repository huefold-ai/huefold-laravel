<?php

namespace HueFold\Laravel\Events;

use HueFold\Laravel\Models\HueFoldPost;

/** Fired after a delivery was applied: clear caches, ping a sitemap, and so on. */
final class PostChanged
{
    public function __construct(
        public readonly HueFoldPost $post,
        public readonly string $type,
    ) {}
}
