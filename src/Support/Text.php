<?php

namespace Opportify\Laravel\Support;

use Stringable;

/**
 * Turns submitted values into clean strings for the API.
 */
final class Text
{
    /**
     * Converts a value to a trimmed string, or null when it is empty.
     *
     * Arrays are flattened (see {@see flatten()}), control characters are
     * removed, whitespace is collapsed (line breaks are kept when $multiline is
     * true) and the result is shortened to $maxLength characters.
     */
    public static function clean(mixed $value, int $maxLength, bool $multiline = false): ?string
    {
        $text = self::flatten($value);

        // Drop control characters except tab and line breaks.
        $text = (string) preg_replace('/[^\P{C}\t\n\r]+/u', '', $text);

        if ($multiline) {
            $text = str_replace(["\r\n", "\r"], "\n", $text);
            $text = (string) preg_replace('/[^\S\n]+/u', ' ', $text);
            $text = (string) preg_replace('/ *\n */', "\n", $text);
            $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);
        } else {
            $text = (string) preg_replace('/\s+/u', ' ', $text);
        }

        $text = trim($text);

        if ($text === '') {
            return null;
        }

        if (mb_strlen($text) > $maxLength) {
            $text = rtrim(mb_substr($text, 0, $maxLength));
        }

        return $text;
    }

    /**
     * Shortens a string so that it has at most $maxLength UTF-16 code units,
     * the unit the API counts string lengths in. Characters outside the Basic
     * Multilingual Plane (such as emoji) count as two. Invalid UTF-8 is read as
     * ISO-8859-1, the historical encoding of HTTP header values.
     */
    public static function limitUtf16(string $text, int $maxLength): string
    {
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'ISO-8859-1');
        }

        if (strlen($text) <= $maxLength) {
            // Every UTF-8 byte sequence is at least as long as its UTF-16 length.
            return $text;
        }

        $result = '';
        $units = 0;
        foreach (mb_str_split($text) as $char) {
            $units += strlen($char) === 4 ? 2 : 1;
            if ($units > $maxLength) {
                break;
            }
            $result .= $char;
        }

        return $result;
    }

    /**
     * Converts scalars, Stringable objects and (nested) arrays of them to a
     * string. Array items are joined with line breaks; other values become an
     * empty string.
     */
    public static function flatten(mixed $value): string
    {
        if ($value === null || is_bool($value)) {
            return '';
        }

        if (is_scalar($value) || $value instanceof Stringable) {
            return (string) $value;
        }

        if (is_iterable($value)) {
            $parts = [];
            foreach ($value as $item) {
                $part = trim(self::flatten($item));
                if ($part !== '') {
                    $parts[] = $part;
                }
            }

            return implode("\n", $parts);
        }

        return '';
    }
}
