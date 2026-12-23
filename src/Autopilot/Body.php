<?php

namespace HueFold\Laravel\Autopilot;

use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use HueFold\Laravel\HueFoldException;

/**
 * An existing article body, cut into parts small enough for one generation, and put together again.
 *
 * The AI only sees text and simple tags. Pictures, tables, embeds and anything else it could damage
 * stay here and are marked [[K1]] in the text; links and inline styles are marked [[1]] … [[/1]].
 * An answer that lost or mixed up a marker is not used: that part stays as it was.
 */
final class Body
{
    /** Characters of HTML in one part. The prompt holds 5,000; the instructions travel apart from it. */
    private const PART = 3200;

    private const LONGEST_BLOCK = 4800;

    public const MAX_PARTS = 12;

    /** Tags whose order must survive a translation; their attributes are put back by position. */
    private const STRUCTURE = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'blockquote'];

    private const BLOCKS = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'blockquote'];

    private const PLAIN_INLINE = ['strong' => 'strong', 'b' => 'strong', 'em' => 'em', 'i' => 'em'];

    /** Inline tags whose text may be rewritten while the tag itself waits here. */
    private const MARKED_INLINE = ['a', 'span', 'u', 's', 'del', 'ins', 'mark', 'small', 'sub', 'sup', 'abbr', 'cite', 'q', 'font', 'strong', 'b', 'em', 'i'];

    /** @var list<array{sent: string, original: string, text: bool, kept: int}> */
    private array $blocks = [];

    /** @var array<int, array{string, string}> marker number → opening and closing tag */
    private array $marks = [];

    /** @var array<int, string> kept number → the block as it was */
    private array $kept = [];

    /** @var list<array{sent: string, original: string}> */
    private array $parts = [];

    /** @var array<string, string> what each structural tag had, by the part it is in */
    private array $attributes = [];

    public function __construct(string $html)
    {
        $loose = [];
        foreach ($this->topLevel($html) as $node) {
            // Text beside the blocks, with its links, is one paragraph.
            if ($node instanceof DOMText || ($node instanceof DOMElement && in_array($node->tagName, [...self::MARKED_INLINE, 'br'], true))) {
                $loose[] = $node;

                continue;
            }
            $this->addBlock($loose);
            $this->addBlock([$node]);
            $loose = [];
        }
        $this->addBlock($loose);
        $this->group();
    }

    /** @return list<string> what to send, one generation each */
    public function sent(): array
    {
        return array_column($this->parts, 'sent');
    }

    public function keptBlocks(): int
    {
        return count($this->kept);
    }

    /**
     * The article with the answers in place.
     *
     * @param  list<?string>  $answers  null for a part that got no answer
     * @param  bool  $sameStructure  a translation must keep every block; a rewrite may split a paragraph
     * @return array{html: string, unchanged: int} how many parts had to stay as they were
     */
    public function join(array $answers, bool $sameStructure): array
    {
        $html = [];
        $unchanged = 0;
        foreach ($this->parts as $i => $part) {
            $new = isset($answers[$i]) ? $this->restore($part['sent'], $answers[$i], $sameStructure) : null;
            $unchanged += $new === null ? 1 : 0;
            $html[] = $new ?? $part['original'];
        }

        return ['html' => implode("\n", $html), 'unchanged' => $unchanged];
    }

    /** @return list<DOMNode> */
    private function topLevel(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }
        $document = new DOMDocument('1.0', 'UTF-8');
        $before = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><!DOCTYPE html><html><body><div>'.$html.'</div></body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $document->encoding = 'UTF-8';
        $body = $document->getElementsByTagName('body')->item(0);

        $nodes = [];
        foreach ($body?->childNodes ?? [] as $child) {
            // The wrapper; a stray closing </div> in the article leaves the rest beside it.
            array_push($nodes, ...($nodes === [] && $child instanceof DOMElement && $child->tagName === 'div' ? iterator_to_array($child->childNodes, false) : [$child]));
        }

        return $nodes;
    }

    /** @param list<DOMNode> $nodes one block, or a run of loose text and inline tags */
    private function addBlock(array $nodes): void
    {
        $original = trim(implode('', array_map(fn (DOMNode $node): string => (string) $node->ownerDocument?->saveHTML($node), $nodes)));
        if ($original === '') {
            return;
        }
        $marks = $this->marks;
        $sent = null;
        $words = (string) preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', implode('', array_map(fn (DOMNode $node): string => $node->textContent, $nodes)));
        // A line that is only a shortcode, such as [gallery id="3"], is not a text.
        if ($words !== '' && ! preg_match('/^\[[^\[\]]+\]$/u', $words)) {
            $isBlock = count($nodes) === 1 && $nodes[0] instanceof DOMElement && in_array($nodes[0]->tagName, self::BLOCKS, true);
            $isLoose = $nodes[0] instanceof DOMText || ($nodes[0] instanceof DOMElement && in_array($nodes[0]->tagName, [...self::MARKED_INLINE, 'br'], true));
            $encoded = $isBlock || $isLoose ? array_map($this->encode(...), $nodes) : [null];
            if (! in_array(null, $encoded, true)) {
                $sent = $isBlock ? $encoded[0] : '<p>'.trim(implode('', $encoded)).'</p>';
            }
        }
        if ($sent !== null && mb_strlen($sent) <= self::LONGEST_BLOCK) {
            $this->blocks[] = ['sent' => $sent, 'original' => $original, 'text' => true, 'kept' => 0];

            return;
        }
        $this->marks = $marks;
        $number = count($this->kept) + 1;
        $this->kept[$number] = $original;
        $this->blocks[] = ['sent' => "<p>[[K{$number}]]</p>", 'original' => $original, 'text' => false, 'kept' => $number];
    }

    /** The node as simple HTML with markers, or null when it holds something the AI could damage. */
    private function encode(DOMNode $node): ?string
    {
        if ($node instanceof DOMText) {
            // The article's own [[…]] must not look like a marker.
            return str_contains($node->textContent, '[[') ? null : self::escape((string) preg_replace('/\s+/u', ' ', $node->textContent));
        }
        if ($node instanceof DOMComment || ! $node instanceof DOMElement) {
            return null;
        }
        $tag = strtolower($node->tagName);
        if ($tag === 'br') {
            return '<br>';
        }
        $mark = null;
        if (! in_array($tag, self::STRUCTURE, true) && ($node->hasAttributes() || ! isset(self::PLAIN_INLINE[$tag]))) {
            if (! in_array($tag, self::MARKED_INLINE, true)) {
                return null;
            }
            $mark = count($this->marks) + 1;
            $this->marks[$mark] = [self::openingTag($node), '</'.$tag.'>'];
        }
        $inner = '';
        foreach ($node->childNodes as $child) {
            $part = $this->encode($child);
            if ($part === null) {
                return null;
            }
            $inner .= $part;
        }
        if (! in_array($tag, self::STRUCTURE, true) && preg_match('/<(?:'.implode('|', self::STRUCTURE).')\b/', $inner)) {
            return null; // a block inside a link or bold text cannot be marked safely
        }
        if ($mark !== null) {
            return "[[{$mark}]]{$inner}[[/{$mark}]]";
        }
        if (in_array($tag, self::STRUCTURE, true)) {
            $attributes = substr(self::openingTag($node), strlen($tag) + 1, -1);

            return "<{$tag}".($attributes !== '' ? ' data-hf="'.$this->remember($attributes).'"' : '').">{$inner}</{$tag}>";
        }

        return '<'.self::PLAIN_INLINE[$tag].'>'.$inner.'</'.self::PLAIN_INLINE[$tag].'>';
    }

    /** A short name for a tag's attributes. It is taken out before anything is sent. */
    private function remember(string $attributes): string
    {
        $name = 'a'.count($this->attributes);
        $this->attributes[$name] = $attributes;

        return $name;
    }

    private function group(): void
    {
        $part = ['sent' => '', 'original' => [], 'text' => false];
        $close = function () use (&$part): void {
            if ($part['original'] !== []) {
                $this->parts[] = ['sent' => $part['sent'], 'original' => implode("\n", $part['original'])];
            }
            $part = ['sent' => '', 'original' => [], 'text' => false];
        };
        foreach ($this->blocks as $block) {
            if ($block['text'] && $part['text'] && mb_strlen(self::bare($part['sent'].$block['sent'])) > self::PART) {
                $close();
            }
            $part['sent'] .= $block['sent'];
            $part['original'][] = $block['original'];
            $part['text'] = $part['text'] || $block['text'];
        }
        if ($part['text']) {
            $close();
        } elseif ($part['original'] !== [] && $this->parts !== []) {
            // Only pictures at the end: they join the last part, so nothing is paid for them.
            $last = array_key_last($this->parts);
            $this->parts[$last]['sent'] .= $part['sent'];
            $this->parts[$last]['original'] .= "\n".implode("\n", $part['original']);
        }
        if (count($this->parts) > self::MAX_PARTS) {
            throw new HueFoldException('This article is too long for Autopilot. Change it in shorter pieces.', 422, 'article_too_long');
        }
    }

    /** What the AI gets: no attribute, not even our own. */
    public static function bare(string $sent): string
    {
        return (string) preg_replace('/ data-hf="a\d+"/', '', $sent);
    }

    private function restore(string $sent, string $answer, bool $sameStructure): ?string
    {
        $answer = (string) preg_replace('/^\s*```[a-z]*\s*|\s*```\s*$/i', '', $answer);
        // A marker that was not in the text marks nothing; without it the words are still right.
        $answer = (string) preg_replace_callback('/\[\[\/?K?\d+\]\]/', fn (array $match): string => str_contains($sent, $match[0]) ? $match[0] : '', $answer);
        $new = Answer::html($answer, implode('|', self::STRUCTURE).'|strong|em|br');
        if ($new === '' || ! self::wellFormed($new) || self::markers($new) !== self::markers($sent)) {
            return null;
        }

        $tag = '/<('.implode('|', self::STRUCTURE).')(?: data-hf="(a\d+)")?>/';
        preg_match_all($tag, $sent, $was);
        preg_match_all($tag, $new, $is);
        if ($was[1] === $is[1]) {
            $i = 0;
            $new = (string) preg_replace_callback($tag, function (array $match) use ($was, &$i): string {
                $name = $was[2][$i++] ?? '';

                return '<'.$match[1].($name !== '' ? $this->attributes[$name] : '').'>';
            }, $new);
        } elseif ($sameStructure) {
            return null;
        }

        // Kept blocks: each alone in its own paragraph, in the same order.
        preg_match_all('/<p>\s*\[\[K(\d+)\]\]\s*<\/p>/', $new, $here);
        preg_match_all('/\[\[K(\d+)\]\]/', $sent, $there);
        if ($here[1] !== $there[1]) {
            return null;
        }
        $new = (string) preg_replace_callback('/\[\[(\/?)(\d+)\]\]/', fn (array $match): string => $this->marks[(int) $match[2]][$match[1] === '' ? 0 : 1], $new);

        return (string) preg_replace_callback('/<p>\s*\[\[K(\d+)\]\]\s*<\/p>/', fn (array $match): string => $this->kept[(int) $match[1]], $new);
    }

    /** @return array<string, int> every marker and how often it is there, in a fixed order */
    private static function markers(string $html): array
    {
        preg_match_all('/\[\[[^\]]*\]\]/', $html, $found);
        $count = array_count_values($found[0]);
        ksort($count);

        return $count;
    }

    /** Tags and markers all close in the order they opened, and no marker reaches over a block. */
    private static function wellFormed(string $html): bool
    {
        preg_match_all('/<(\/?)([a-z0-9]+)[^>]*>|\[\[(\/?)(\d+)\]\]/', $html, $tokens, PREG_SET_ORDER);
        $open = [];
        foreach ($tokens as $token) {
            $isMarker = isset($token[4]);
            $name = $isMarker ? '#'.$token[4] : $token[2];
            $closes = ($isMarker ? $token[3] : $token[1]) === '/';
            if ($name === 'br') {
                continue;
            }
            if ($closes) {
                if (array_pop($open) !== $name) {
                    return false;
                }
            } else {
                if (in_array($name, self::STRUCTURE, true) && array_filter($open, fn (string $outer): bool => ! in_array($outer, self::STRUCTURE, true)) !== []) {
                    return false;
                }
                $open[] = $name;
            }
        }

        return $open === [];
    }

    private static function openingTag(DOMElement $node): string
    {
        $tag = '<'.strtolower($node->tagName);
        foreach ($node->attributes as $attribute) {
            $tag .= ' '.$attribute->nodeName.'="'.htmlspecialchars($attribute->nodeValue ?? '', ENT_COMPAT | ENT_SUBSTITUTE, 'UTF-8').'"';
        }

        return $tag.'>';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
