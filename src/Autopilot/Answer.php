<?php

namespace HueFold\Laravel\Autopilot;

/**
 * The AI's answer, made safe for the site's form: only the fields that were asked for, plain text
 * without tags, a small set of HTML tags without attributes, and only ids that exist.
 */
final class Answer
{
    private const TAGS = 'p|h2|h3|ul|ol|li|strong|em|blockquote|br';

    /**
     * @param  list<string>  $wanted
     * @param  array<string, mixed>  $context  what the form held (for the slug)
     * @return array<string, array{kind: string, options: list<mixed>}> name → its versions; a field the answer left out is missing here
     */
    public static function read(ArticleMap $map, array $wanted, string $text, array $context = []): array
    {
        $fields = array_intersect_key($map->fields(), array_flip($wanted));
        $relations = array_intersect_key($map->relations(), array_flip($wanted));
        $data = self::decode($text, [...array_keys($fields), ...array_keys($relations)]);
        $choices = Prompt::choices($map, $wanted);

        $clean = [];
        foreach ($fields as $name => $field) {
            if ($field['type'] === 'slug') {
                continue;
            }
            $values = is_array($data[$name] ?? null) ? array_values($data[$name]) : [$data[$name] ?? null];
            $options = [];
            foreach (array_slice($values, 0, $choices) as $value) {
                $value = is_scalar($value) ? (string) $value : '';
                $value = $field['type'] === 'html' ? self::html($value) : self::text($value, $field['max']);
                if ($value !== '' && ! in_array($value, $options, true)) {
                    $options[] = $value;
                }
            }
            if ($options !== []) {
                $clean[$name] = ['kind' => $field['type'] === 'html' ? 'html' : 'text', 'options' => $options];
            }
        }
        foreach ($fields as $name => $field) {
            if ($field['type'] !== 'slug') {
                continue;
            }
            $from = $clean[$field['from']]['options'][0] ?? $context[$field['from']] ?? '';
            $slug = is_string($from) ? $map->uniqueSlug($name, $from, is_string($context[$name] ?? null) ? $context[$name] : '') : '';
            if ($slug !== '') {
                $clean[$name] = ['kind' => 'text', 'options' => [$slug]];
            }
        }
        foreach ($relations as $name => $relation) {
            if (! is_array($data[$name] ?? null)) {
                continue;
            }
            $options = $map->options($name);
            $picked = [];
            foreach ($data[$name] as $id) {
                if (is_scalar($id) && isset($options[$id]) && count($picked) < $relation['pick']) {
                    $picked[(string) $id] = ['id' => (string) $id, 'label' => $options[$id]];
                }
            }
            if ($picked !== []) {
                $clean[$name] = ['kind' => 'ids', 'options' => [array_values($picked)]];
            }
        }

        // In the order the site lists them.
        return array_replace(array_intersect_key(array_flip([...array_keys($map->fields()), ...array_keys($map->relations())]), $clean), $clean);
    }

    /**
     * The JSON object in the text. When the whole object does not parse (cut short, or real line
     * breaks inside a string), every key that is complete is still used.
     *
     * @param  list<string>  $names
     * @return array<string, mixed>
     */
    private static function decode(string $text, array $names): array
    {
        $start = strpos($text, '{');
        if ($start === false) {
            return [];
        }
        $json = substr($text, $start);
        $end = strrpos($json, '}');
        $data = $end === false ? null : json_decode(substr($json, 0, $end + 1), true);
        if (is_array($data)) {
            return $data;
        }

        $found = [];
        foreach ($names as $name) {
            $value = '"(?:[^"\\\\]++|\\\\.)*+"';
            if (! preg_match('/"'.preg_quote($name, '/').'"\s*:\s*('.$value.'|\[(?:[^\]"]++|'.$value.')*+\])/su', $json, $match)) {
                continue;
            }
            $decoded = json_decode(str_replace(["\r\n", "\n", "\r", "\t"], ['\n', '\n', '\n', ' '], $match[1]), true);
            if ($decoded !== null) {
                $found[$name] = $decoded;
            }
        }

        return $found;
    }

    private static function text(string $value, int $max): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5)));
        if (mb_strlen($value) <= $max) {
            return $value;
        }
        $cut = mb_substr($value, 0, $max);
        $space = mb_strrpos($cut, ' ');

        // At a word, unless that would throw most of it away.
        return rtrim($space !== false && $space > $max * 0.6 ? mb_substr($cut, 0, $space) : $cut, ' ,;:-');
    }

    /** Only the tags in $tags survive, without attributes; every other < or > becomes text. */
    public static function html(string $value, string $tags = self::TAGS): string
    {
        $value = (string) preg_replace('/<(script|style|iframe|svg|template|noscript|textarea|title)\b.*?(?:<\/\1\s*>|$)/isu', '', $value);
        $value = (string) preg_replace('/<!--.*?(?:-->|$)/su', '', $value);
        if (! str_contains('|'.$tags.'|', '|h1|')) {
            $value = (string) preg_replace('/<(\/?)h1\b/i', '<$1h2', $value);
        }
        $value = (string) preg_replace('/<(\/?)b\b(?=[\s>])/i', '<$1strong', $value);
        $value = (string) preg_replace('/<(\/?)i\b(?=[\s>])/i', '<$1em', $value);
        $value = strip_tags($value, '<'.str_replace('|', '><', $tags).'>');
        $value = (string) preg_replace('/<(\/?)('.$tags.')\b[^>]*>/i', '<$1$2>', $value);

        $html = '';
        foreach (preg_split('/(<\/?(?:'.$tags.')>)/i', $value, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $i => $part) {
            $html .= $i % 2 === 1 ? strtolower($part) : htmlspecialchars($part, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
        }
        // Space between blocks goes; a space between <strong> and <em> is a word space and stays.
        $block = '<\/?(?:p|h[1-6]|ul|ol|li|blockquote)>';
        $html = trim((string) preg_replace('/(?<=>)\s+(?='.$block.')|('.$block.')\s+/iu', '$1', $html));

        // An answer without any block is one paragraph per line.
        return $html === '' || preg_match('/<(?:p|h[1-6]|ul|ol|blockquote)>/', $html) ? $html
            : '<p>'.implode('</p><p>', array_filter(array_map('trim', preg_split('/\n+/', $html) ?: []))).'</p>';
    }
}
