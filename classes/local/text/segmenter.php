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
 * GSM 03.38 (GSM-7) vs UCS-2 detection and exact SMS segment counting.
 *
 * Rules (3GPP TS 23.038 / 23.040):
 * - GSM-7: 160 septets in one SMS; a concatenated SMS carries 153 per part (7 bytes of UDH).
 *   Characters from the extension table (^ { } \ [ ~ ] | € and form feed) take 2 septets
 *   (escape + char) and an escape pair is never split across parts.
 * - UCS-2: any character outside GSM-7 switches the whole message to UCS-2: 70 code units in
 *   one SMS, 67 per part. Characters above U+FFFF (emoji) take 2 units (a surrogate pair) and
 *   are never split across parts.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class segmenter {
    /** @var string GSM 7-bit default alphabet. */
    public const GSM7 = 'gsm7';
    /** @var string UCS-2 (UTF-16) encoding. */
    public const UCS2 = 'ucs2';

    /** @var int Septets in a single GSM-7 SMS. */
    public const GSM7_SINGLE = 160;
    /** @var int Septets per part of a concatenated GSM-7 SMS. */
    public const GSM7_PART = 153;
    /** @var int Code units in a single UCS-2 SMS. */
    public const UCS2_SINGLE = 70;
    /** @var int Code units per part of a concatenated UCS-2 SMS. */
    public const UCS2_PART = 67;

    /** @var string GSM-7 basic character set (escape excluded). */
    private const BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?"
        . "¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

    /** @var string GSM-7 extension table (each costs 2 septets). */
    private const EXTENSION = "^{}\\[~]|€\f";

    /** @var array<string, int>|null Lookup: character => septet cost. */
    private static ?array $gsmcost = null;

    /**
     * Septet cost of one character, or null when it is not representable in GSM-7.
     *
     * @param string $char One UTF-8 character
     * @return int|null
     */
    public static function gsm_cost(string $char): ?int {
        if (self::$gsmcost === null) {
            self::$gsmcost = [];
            foreach (mb_str_split(self::BASIC) as $c) {
                self::$gsmcost[$c] = 1;
            }
            foreach (mb_str_split(self::EXTENSION) as $c) {
                self::$gsmcost[$c] = 2;
            }
        }
        return self::$gsmcost[$char] ?? null;
    }

    /**
     * UTF-16 code units of one character (2 for astral-plane characters such as emoji).
     *
     * @param string $char
     * @return int
     */
    public static function ucs2_cost(string $char): int {
        return mb_ord($char, 'UTF-8') > 0xFFFF ? 2 : 1;
    }

    /**
     * Whether the whole text fits the GSM-7 alphabet.
     *
     * @param string $text
     * @return bool
     */
    public function is_gsm7(string $text): bool {
        foreach (mb_str_split($text) as $char) {
            if (self::gsm_cost($char) === null) {
                return false;
            }
        }
        return true;
    }

    /**
     * Encoding the text needs.
     *
     * @param string $text
     * @return string self::GSM7 or self::UCS2
     */
    public function detect_encoding(string $text): string {
        return $this->is_gsm7($text) ? self::GSM7 : self::UCS2;
    }

    /**
     * Analyse a text: encoding, units and exact number of parts.
     *
     * @param string $text
     * @param string|null $encoding Force an encoding (null = detect)
     * @return segment_info
     */
    public function analyse(string $text, ?string $encoding = null): segment_info {
        $encoding = $encoding ?? $this->detect_encoding($text);
        $costs = $this->costs($text, $encoding);
        $units = array_sum($costs);
        return new segment_info($encoding, $units, $this->count_parts($costs, $encoding), count($costs));
    }

    /**
     * Per-character costs in an encoding.
     *
     * @param string $text
     * @param string $encoding
     * @return int[]
     */
    public function costs(string $text, string $encoding): array {
        $costs = [];
        foreach (mb_str_split($text) as $char) {
            $costs[] = $encoding === self::GSM7 ? (self::gsm_cost($char) ?? 1) : self::ucs2_cost($char);
        }
        return $costs;
    }

    /**
     * Number of parts for a list of character costs, never splitting a multi-unit character.
     *
     * @param int[] $costs
     * @param string $encoding
     * @return int
     */
    public function count_parts(array $costs, string $encoding): int {
        [$single, $part] = self::limits($encoding);
        $total = array_sum($costs);
        if ($total <= $single) {
            return 1;
        }
        $parts = 1;
        $used = 0;
        foreach ($costs as $cost) {
            if ($used + $cost > $part) {
                $parts++;
                $used = 0;
            }
            $used += $cost;
        }
        return $parts;
    }

    /**
     * Max units in [single SMS, one part of a concatenated SMS] for an encoding.
     *
     * @param string $encoding
     * @return int[]
     */
    public static function limits(string $encoding): array {
        return $encoding === self::GSM7
            ? [self::GSM7_SINGLE, self::GSM7_PART]
            : [self::UCS2_SINGLE, self::UCS2_PART];
    }

    /**
     * Largest number of units that fits in a number of parts (ignoring split rules).
     *
     * @param string $encoding
     * @param int $parts
     * @return int
     */
    public static function capacity(string $encoding, int $parts): int {
        [$single, $part] = self::limits($encoding);
        return $parts <= 1 ? $single : $part * $parts;
    }
}
