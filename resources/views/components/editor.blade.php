@props([
    'name',
    'value' => '',
    'toolbar' => 'studio',
    'theme' => 'light',
    'label' => null,
    'notice' => true,
    'assets' => true,
])
{{--
    HueFold's document editor. The textarea stays the form field: the editor writes its HTML into
    it on every change, so validation, old() and saving work as with any textarea. Content the
    editor would partly drop (images, embeds, unknown wrappers, classes) keeps the plain textarea.
    The script attaches itself when the page loads; no inline script is needed.
--}}
@if ($assets)
@once
<link rel="stylesheet" href="{{ \HueFold\Laravel\Editor::assetUrl('huefold-editor.css') }}">
<script src="{{ \HueFold\Laravel\Editor::assetUrl('huefold-editor.js') }}" defer></script>
@endonce
@endif
<textarea
    name="{{ $name }}"
    data-huefold-editor
    data-toolbar="{{ in_array($toolbar, ['studio', 'classic', 'none'], true) ? $toolbar : 'studio' }}"
    data-theme="{{ in_array($theme, ['light', 'dark', 'auto'], true) ? $theme : 'light' }}"
    data-notice="{{ $notice ? 'true' : 'false' }}"
    aria-label="{{ $label ?? \Illuminate\Support\Str::headline($name) }}"
    rows="12"
    {{ $attributes }}
>{{ $value }}</textarea>
