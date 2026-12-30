<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace message_africastalking\local\text;

/**
 * Smart truncation: fits a message into a budget of SMS parts or characters.
 *
 * It cuts at a word boundary when one is close to the limit, never splits a multi-unit
 * character, and appends an ellipsis that does not change the encoding ("..." in GSM-7,
 * "…" in UCS-2 and WhatsApp).
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class truncator {
    /** @var float Only back off to a word boundary if it keeps at least this share of the text. */
    private const WORD_BOUNDARY_RATIO = 0.8;

    /** @var array<string, string> Typographic characters that force UCS-2, and their GSM-7 twins. */
    private const GSM_REPLACEMENTS = [
        "\u{2018}" => "'", "\u{2019}" => "'", "\u{201A}" => "'", "\u{2032}" => "'",
        "\u{201C}" => '"', "\u{201D}" => '"', "\u{201E}" => '"', "\u{2033}" => '"',
        "\u{2013}" => '-', "\u{2014}" => '-', "\u{2212}" => '-',
        "\u{2026}" => '...', "\u{00A0}" => ' ', "\u{2022}" => '-', "\u{00B7}" => '-',
        "\u{2009}" => ' ', "\u{200B}" => '', "\u{00AD}" => '',
    ];

    /**
     * Constructor.
     *
     * @param segmenter $segmenter
     */
    public function __construct(
        /** @var segmenter SMS analyser. */
        private readonly segmenter $segmenter = new segmenter(),
    ) {
    }

    /**
     * Replace typographic punctuation with GSM-7 equivalents so a message does not fall back to UCS-2
     * (which costs more than double) just because of a curly quote.
     *
     * @param string $text
     * @return string
     */
    public function gsm_friendly(string $text): string {
        return strtr($text, self::GSM_REPLACEMENTS);
    }

    /**
     * Fit a text into at most $maxparts SMS parts.
     *
     * @param string $text
     * @param int $maxparts 1..10
     * @return array{0: string, 1: bool} [text, truncated?]
     */
    public function fit_sms(string $text, int $maxparts): array {
        $maxparts = max(1, min(10, $maxparts));
        $encoding = $this->segmenter->detect_encoding($text);
        if ($this->segmenter->analyse($text, $encoding)->segments <= $maxparts) {
            return [$text, false];
        }
        $ellipsis = $encoding === segmenter::GSM7 ? '...' : "\u{2026}";
        $chars = mb_str_split($text);
        $costs = $this->segmenter->costs($text, $encoding);
        $ellipsiscosts = $this->segmenter->costs($ellipsis, $encoding);

        // Largest prefix that still fits together with the ellipsis.
        $low = 0;
        $high = count($chars);
        while ($low < $high) {
            $mid = intdiv($low + $high + 1, 2);
            $trial = array_merge(array_slice($costs, 0, $mid), $ellipsiscosts);
            if ($this->segmenter->count_parts($trial, $encoding) <= $maxparts) {
                $low = $mid;
            } else {
                $high = $mid - 1;
            }
        }
        $prefix = $this->cut_at_word($chars, $low);
        return [$prefix . $ellipsis, true];
    }

    /**
     * Fit a text into at most $maxchars characters (WhatsApp).
     *
     * @param string $text
     * @param int $maxchars
     * @return array{0: string, 1: bool} [text, truncated?]
     */
    public function fit_chars(string $text, int $maxchars): array {
        $maxchars = max(20, $maxchars);
        if (\core_text::strlen($text) <= $maxchars) {
            return [$text, false];
        }
        $chars = mb_str_split($text);
        $prefix = $this->cut_at_word($chars, $maxchars - 1);
        return [$prefix . "\u{2026}", true];
    }

    /**
     * Back off to the last word boundary when that keeps most of the text, then trim.
     *
     * @param string[] $all All characters of the original text
     * @param int $length Number of characters that fit
     * @return string
     */
    private function cut_at_word(array $all, int $length): string {
        $chars = array_slice($all, 0, $length);
        $text = implode('', $chars);
        if (isset($all[$length]) && preg_match('/\s/u', $all[$length])) {
            // The cut falls exactly on a word boundary already.
            return rtrim($text, " \t\n\r,;:-");
        }
        for ($i = $length - 1; $i >= 0; $i--) {
            if (preg_match('/\s/u', $chars[$i])) {
                if ($i >= (int) floor($length * self::WORD_BOUNDARY_RATIO)) {
                    $text = implode('', array_slice($chars, 0, $i));
                }
                break;
            }
        }
        return rtrim($text, " \t\n\r,;:-");
    }
}
