@props([
    'article',
    'theme' => 'light',
    'title' => 'Write with HueFold',
    'form' => null,
    'assets' => true,
])
{{--
    Autopilot: HueFold writes the fields listed in huefold.autopilot.articles.{article}, the person
    reviews them, and the ticked ones go into the form around this panel. The site's own button saves.
    Shown only to people the article's policy allows. Put it inside the <form> (or pass form="#id").
--}}
@php($map = \HueFold\Laravel\Autopilot\ArticleMap::findOrExplain($article))
@if ($map->allowed())
@php($picture = $map->image())
@if ($assets)
@once
<link rel="stylesheet" href="{{ \HueFold\Laravel\Autopilot\Assets::url('huefold-autopilot.css') }}">
<script src="{{ \HueFold\Laravel\Autopilot\Assets::url('huefold-autopilot.js') }}" defer></script>
@endonce
@endif
<section
    hidden
    data-huefold-autopilot
    data-theme="{{ in_array($theme, ['light', 'dark', 'auto'], true) ? $theme : 'light' }}"
    data-config="{{ json_encode($map->forPage($form), JSON_THROW_ON_ERROR) }}"
    aria-label="{{ $title }}"
    {{ $attributes->class('hf-ap hf-ap-panel') }}
>
    <h2>✨ {{ $title }}</h2>
    {{-- No name attributes: nothing here is sent with the site's form. --}}
    <textarea class="hf-ap-topic" data-hf-ap-topic maxlength="500" rows="2" aria-label="What is the article about?" placeholder="What is the article about?"></textarea>
    <div class="hf-ap-bar">
        <label>What to do
            <select data-hf-ap-task>
                <option value="write">Write something new</option>
                <option value="rewrite">Improve what is here</option>
                <option value="translate">Translate what is here</option>
            </select>
        </label>
        <label data-hf-ap-for="translate" hidden>Into
            <input type="text" data-hf-ap-language maxlength="40" placeholder="Hindi" autocomplete="off">
        </label>
        <label data-hf-ap-for="write">Tone
            <select data-hf-ap-tone>
                @foreach (\HueFold\Laravel\Autopilot\Prompt::TONES as $tone)
                    <option value="{{ $tone }}">{{ ucfirst($tone) }}</option>
                @endforeach
            </select>
        </label>
        <label data-hf-ap-for="write">Length
            <select data-hf-ap-length>
                @foreach (\HueFold\Laravel\Autopilot\Prompt::WORDS as $length => $words)
                    <option value="{{ $length }}" @selected($length === 'standard')>{{ ucfirst($length) }} (about {{ $words }} words)</option>
                @endforeach
            </select>
        </label>
        @if ($map->urlFor('') !== null)
            <button type="button" class="hf-ap-button" data-hf-ap-check>Check article</button>
        @endif
        <button type="button" class="hf-ap-button is-primary" data-hf-ap-start>Write article</button>
    </div>
    <details>
        <summary>Fields to write</summary>
        <div class="hf-ap-fields">
            @foreach ([...$map->fields(), ...$map->relations()] as $name => $field)
                <label><input type="checkbox" value="{{ $name }}" data-hf-ap-field checked> {{ $field['label'] }}</label>
            @endforeach
        </div>
    </details>
    <div data-hf-ap-box></div>
    @if ($picture !== null)
        <div class="hf-ap-part" data-hf-ap-picture>
            <h3>Thumbnail</h3>
            <div class="hf-ap-bar">
                <label class="hf-ap-wide">What should it show? (optional)
                    <input type="text" data-hf-ap-describe maxlength="500" autocomplete="off">
                </label>
                @if ($picture['template'] !== null)
                    <button type="button" class="hf-ap-button" data-hf-ap-picture-template>Use my HueFold template</button>
                @endif
                <button type="button" class="hf-ap-button" data-hf-ap-picture-ai>Make a picture with AI</button>
            </div>
            <div data-hf-ap-picture-box></div>
        </div>
    @endif
</section>
@endif
