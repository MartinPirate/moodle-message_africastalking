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

namespace message_africastalking\local\outbox;

/**
 * Outbox message states.
 *
 * queued -> sending -> sent -> delivered
 *                   \-> retry (transient error, backoff) -> sending ...
 *                   \-> failed (rejected, retries exhausted, or failed delivery report)
 * deferred: waiting for the recipient's quiet hours to end. capped: daily cap reached, never sent.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class status {
    /** @var string Waiting for its first attempt. */
    public const QUEUED = 'queued';
    /** @var string Being handed to the provider right now. */
    public const SENDING = 'sending';
    /** @var string Held until quiet hours end. */
    public const DEFERRED = 'deferred';
    /** @var string Transient failure, waiting for the next attempt. */
    public const RETRY = 'retry';
    /** @var string Accepted by the provider, no delivery report yet. */
    public const SENT = 'sent';
    /** @var string Delivery confirmed by the provider. */
    public const DELIVERED = 'delivered';
    /** @var string Permanent failure. */
    public const FAILED = 'failed';
    /** @var string Not sent: the user's daily cap was reached. */
    public const CAPPED = 'capped';

    /** @var string[] States the queue task picks up. */
    public const DUE = [self::QUEUED, self::DEFERRED, self::RETRY];

    /** @var string[] States that do not count against the daily cap. */
    public const NOT_BILLABLE = [self::CAPPED];

    /** @var string[] All states, for filters. */
    public const ALL = [self::QUEUED, self::SENDING, self::DEFERRED, self::RETRY, self::SENT,
        self::DELIVERED, self::FAILED, self::CAPPED];

    /**
     * Whether a delivery report may move a message from $current to $new.
     *
     * Monotonic guard: providers can deliver reports out of order (a late "Sent" after "Success"),
     * and a report must never resurrect a message that is already final.
     *
     * @param string $current
     * @param string $new
     * @return bool
     */
    public static function can_transition(string $current, string $new): bool {
        if (in_array($current, [self::DELIVERED, self::FAILED, self::CAPPED], true)) {
            return false;
        }
        if ($current === self::SENT && $new === self::SENT) {
            return false;
        }
        return in_array($new, [self::SENT, self::DELIVERED, self::FAILED], true);
    }

    /**
     * Bootstrap badge class for a state.
     *
     * @param string $status
     * @return string
     */
    public static function badge(string $status): string {
        return match ($status) {
            self::DELIVERED => 'bg-success',
            self::SENT => 'bg-info text-dark',
            self::FAILED => 'bg-danger',
            self::CAPPED => 'bg-dark',
            self::RETRY, self::DEFERRED => 'bg-warning text-dark',
            default => 'bg-secondary',
        };
    }
}
