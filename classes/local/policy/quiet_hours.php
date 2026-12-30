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

namespace message_africastalking\local\policy;

/**
 * Quiet hours in the recipient's own timezone (windows may wrap midnight, DST-safe).
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class quiet_hours {
    /** @var int|null Start, minutes after midnight. */
    private ?int $start;
    /** @var int|null End, minutes after midnight. */
    private ?int $end;
    /** @var \DateTimeZone Recipient timezone. */
    private \DateTimeZone $timezone;

    /**
     * Constructor.
     *
     * @param string $start "HH:MM" or '' (no quiet hours)
     * @param string $end "HH:MM" or ''
     * @param \DateTimeZone $timezone
     */
    public function __construct(string $start, string $end, \DateTimeZone $timezone) {
        $this->start = self::parse_time($start);
        $this->end = self::parse_time($end);
        $this->timezone = $timezone;
    }

    /**
     * Parse "HH:MM" (24h) into minutes after midnight.
     *
     * @param string $value
     * @return int|null
     */
    public static function parse_time(string $value): ?int {
        if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($value), $m)) {
            return null;
        }
        return (int) $m[1] * 60 + (int) $m[2];
    }

    /**
     * Whether quiet hours are configured.
     *
     * @return bool
     */
    public function is_enabled(): bool {
        return $this->start !== null && $this->end !== null && $this->start !== $this->end;
    }

    /**
     * Whether a moment falls inside the quiet window.
     *
     * @param int $timestamp
     * @return bool
     */
    public function is_quiet(int $timestamp): bool {
        if (!$this->is_enabled()) {
            return false;
        }
        $local = (new \DateTimeImmutable('@' . $timestamp))->setTimezone($this->timezone);
        $minute = (int) $local->format('G') * 60 + (int) $local->format('i');
        if ($this->start < $this->end) {
            return $minute >= $this->start && $minute < $this->end;
        }
        // Window wraps midnight, for example 21:00 to 06:30.
        return $minute >= $this->start || $minute < $this->end;
    }

    /**
     * First moment at or after $timestamp outside quiet hours.
     *
     * @param int $timestamp
     * @return int
     */
    public function next_allowed(int $timestamp): int {
        if (!$this->is_quiet($timestamp)) {
            return $timestamp;
        }
        $local = (new \DateTimeImmutable('@' . $timestamp))->setTimezone($this->timezone);
        $end = $local->setTime(intdiv($this->end, 60), $this->end % 60);
        if ($end->getTimestamp() <= $timestamp) {
            $end = $end->modify('+1 day')->setTime(intdiv($this->end, 60), $this->end % 60);
        }
        return $end->getTimestamp();
    }
}
