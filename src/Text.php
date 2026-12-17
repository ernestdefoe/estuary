<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary;

/** Short plain-text excerpts from Markdown, BBCode or HTML source. */
final class Text
{
    public const EXCERPT = 220;

    public static function excerpt(?string $source, int $length = self::EXCERPT): ?string
    {
        if ($source === null) {
            return null;
        }

        $text = strip_tags($source);
        // Images and links keep their words, code fences and BBCode tags go, Markdown marks go.
        $text = (string) preg_replace('/!\[[^\]]*\]\([^)]*\)/u', ' ', $text);
        $text = (string) preg_replace('/\[([^\]]+)\]\([^)]*\)/u', '$1', $text);
        $text = (string) preg_replace('/```.*?```/su', ' ', $text);
        $text = (string) preg_replace('/\[\/?[a-z*][^\]]*\]/iu', '', $text);
        $text = (string) preg_replace('/^\s{0,3}(#{1,6}|>|[-*+]|\d+\.)\s+/mu', '', $text);
        $text = (string) preg_replace('/(\*\*|__|~~|`|\|\|)/u', '', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        if ($text === '') {
            return null;
        }
        if (mb_strlen($text) <= $length) {
            return $text;
        }

        $cut = mb_substr($text, 0, $length);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space !== false && $space > $length * 0.6 ? mb_substr($cut, 0, $space) : $cut, ' ,.;:-').'…';
    }
}
