@props(['post'])
{{-- <x-huefold::post :post="$post" /> inside your layout. Put <x-huefold::head :post="$post" /> in <head>. --}}
<article {{ $attributes->merge(['class' => 'huefold-post']) }}>
    <h1>{{ $post->title }}</h1>
    {!! $post->html !!}
</article>
