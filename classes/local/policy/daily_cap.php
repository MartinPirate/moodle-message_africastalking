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

use message_africastalking\local\outbox\repository;

/**
 * Per-user daily message cap, counted from midnight in the recipient's timezone.
 *
 * Capped messages are recorded (status "capped") but do not count, so the cap is about
 * messages that actually cost money.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class daily_cap {
    /**
     * Constructor.
     *
     * @param repository $repository
     * @param int $cap Messages per day, 0 = unlimited
     */
    public function __construct(
        /** @var repository Outbox storage. */
        private readonly repository $repository,
        /** @var int Cap. */
        private readonly int $cap,
    ) {
    }

    /**
     * Start of the local day that contains $timestamp.
     *
     * @param int $timestamp
     * @param \DateTimeZone $timezone
     * @return int
     */
    public static function day_start(int $timestamp, \DateTimeZone $timezone): int {
        return (new \DateTimeImmutable('@' . $timestamp))->setTimezone($timezone)->setTime(0, 0)->getTimestamp();
    }

    /**
     * Messages counted against the cap today.
     *
     * @param int $userid
     * @param int $now
     * @param \DateTimeZone $timezone
     * @return int
     */
    public function used(int $userid, int $now, \DateTimeZone $timezone): int {
        return $this->repository->count_billable_since($userid, self::day_start($now, $timezone));
    }

    /**
     * Whether the user already reached the cap today.
     *
     * @param int $userid
     * @param int $now
     * @param \DateTimeZone $timezone
     * @return bool
     */
    public function is_reached(int $userid, int $now, \DateTimeZone $timezone): bool {
        return $this->cap > 0 && $this->used($userid, $now, $timezone) >= $this->cap;
    }
}
