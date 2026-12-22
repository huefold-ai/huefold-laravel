@props(['post'])
<title>{{ $post->seo_title ?: $post->title }}</title>
<meta name="description" content="{{ $post->seo_description }}">
<link rel="canonical" href="{{ $post->canonical_url }}">
<meta name="robots" content="{{ $post->status === 'live' ? 'index, follow, max-image-preview:large' : 'noindex' }}">
@if ($post->json_ld)
<script type="application/ld+json">{!! json_encode($post->json_ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endif
