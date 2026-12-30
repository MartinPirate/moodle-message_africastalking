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
 * Result of analysing a text for SMS: encoding, length in encoding units and parts billed.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class segment_info {
    /**
     * Constructor.
     *
     * @param string $encoding segmenter::GSM7 or segmenter::UCS2
     * @param int $units Septets (GSM-7, extension characters count 2) or UTF-16 code units (UCS-2)
     * @param int $segments Number of SMS parts (1 for a single message, n for a concatenated one)
     * @param int $characters Number of user-visible characters (code points)
     */
    public function __construct(
        /** @var string Encoding. */
        public readonly string $encoding,
        /** @var int Units in that encoding. */
        public readonly int $units,
        /** @var int SMS parts. */
        public readonly int $segments,
        /** @var int Characters. */
        public readonly int $characters,
    ) {
    }
}
