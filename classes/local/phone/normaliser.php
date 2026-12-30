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

namespace message_africastalking\local\phone;

/**
 * Normalises free-typed phone numbers to E.164 for the African markets the plugin supports.
 *
 * Accepts the shapes people actually type: "0712 345 678", "+254 712-345-678", "00254712345678",
 * "254712345678", "712345678" (no trunk zero) and the common "+2540712345678" mistake. Only
 * mobile ranges are accepted, because SMS and WhatsApp need a mobile line.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class normaliser {
    /**
     * Supported countries: ISO code => [calling code, national mobile number pattern (no trunk 0)].
     *
     * Patterns follow each regulator's mobile numbering plan (subscriber number length and leading digits).
     */
    public const COUNTRIES = [
        'KE' => ['254', '/^(7\d{8}|1[01]\d{7})$/'], // Kenya: 07xx / 01xx, 9 digits.
        'NG' => ['234', '/^[789][01]\d{8}$/'], // Nigeria: 070x/080x/081x/090x/091x, 10 digits.
        'UG' => ['256', '/^7\d{8}$/'], // Uganda: 07xx, 9 digits.
        'TZ' => ['255', '/^[67]\d{8}$/'], // Tanzania: 06xx / 07xx, 9 digits.
        'RW' => ['250', '/^7[2389]\d{7}$/'], // Rwanda: 072/073/078/079, 9 digits.
        'ZA' => ['27', '/^[678]\d{8}$/'], // South Africa: 06x/07x/08x, 9 digits.
        'GH' => ['233', '/^(2[034678]|5[03459])\d{7}$/'], // Ghana: 020/024/026/027/050/054/055/059..., 9 digits.
    ];

    /** @var string ISO code used for numbers typed without a country code. */
    private string $defaultcountry;

    /**
     * Constructor.
     *
     * @param string $defaultcountry ISO 3166 alpha-2 code for local numbers (falls back to KE if unsupported)
     */
    public function __construct(string $defaultcountry = 'KE') {
        $defaultcountry = strtoupper(trim($defaultcountry));
        $this->defaultcountry = isset(self::COUNTRIES[$defaultcountry]) ? $defaultcountry : 'KE';
    }

    /**
     * Normalise a phone number to E.164 (for example +254712345678).
     *
     * @param string|null $input What the user typed
     * @return string|null E.164 number, or null when it is not a valid mobile number in a supported country
     */
    public function normalise(?string $input): ?string {
        $parsed = $this->parse($input);
        return $parsed === null ? null : '+' . self::COUNTRIES[$parsed[0]][0] . $parsed[1];
    }

    /**
     * ISO country of a number (any accepted input shape).
     *
     * @param string|null $input
     * @return string|null ISO code or null when invalid
     */
    public function country_of(?string $input): ?string {
        $parsed = $this->parse($input);
        return $parsed === null ? null : $parsed[0];
    }

    /**
     * Parse into [iso, national significant number].
     *
     * @param string|null $input
     * @return array|null
     */
    private function parse(?string $input): ?array {
        if ($input === null) {
            return null;
        }
        $input = trim($input);
        if ($input === '' || strlen($input) > 32) {
            return null;
        }
        // Only digits, one leading plus and visual separators are allowed.
        if (!preg_match('/^\+?[\d\s\-\.\(\)\/]+$/', $input)) {
            return null;
        }
        $international = str_starts_with($input, '+');
        $digits = preg_replace('/\D/', '', $input);
        if (!$international && str_starts_with($digits, '00')) {
            $international = true;
            $digits = substr($digits, 2);
        }

        if ($international) {
            return $this->match_international($digits);
        }

        // Without a plus: a full international number typed without it ("254712345678")?
        $match = $this->match_international($digits);
        if ($match !== null) {
            return $match;
        }

        // A local number for the default country, with or without the trunk 0.
        $national = str_starts_with($digits, '0') ? substr($digits, 1) : $digits;
        return $this->valid_national($this->defaultcountry, $national) ? [$this->defaultcountry, $national] : null;
    }

    /**
     * Match digits that start with a calling code.
     *
     * @param string $digits
     * @return array|null [iso, nsn]
     */
    private function match_international(string $digits): ?array {
        foreach (self::COUNTRIES as $iso => [$code]) {
            if (!str_starts_with($digits, $code)) {
                continue;
            }
            $national = substr($digits, strlen($code));
            // Tolerate "+254 0712..." (trunk zero kept after the country code).
            if (str_starts_with($national, '0')) {
                $national = substr($national, 1);
            }
            if ($this->valid_national($iso, $national)) {
                return [$iso, $national];
            }
        }
        return null;
    }

    /**
     * Whether a national significant number is a mobile number in a country.
     *
     * @param string $iso
     * @param string $national
     * @return bool
     */
    private function valid_national(string $iso, string $national): bool {
        return (bool) preg_match(self::COUNTRIES[$iso][1], $national);
    }

    /**
     * Mask a number for display in lists (keeps country code and last 3 digits).
     *
     * @param string $e164
     * @return string
     */
    public static function mask(string $e164): string {
        $len = strlen($e164);
        if ($len < 8) {
            return $e164;
        }
        return substr($e164, 0, 4) . str_repeat('•', $len - 7) . substr($e164, -3);
    }
}
