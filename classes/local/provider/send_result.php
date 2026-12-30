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

namespace message_africastalking\local\provider;

/**
 * What a provider said about a send attempt.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class send_result {
    /** @var string Provider accepted the message. */
    public const ACCEPTED = 'accepted';
    /** @var string Permanent rejection (invalid number, blacklisted, bad sender id...). */
    public const REJECTED = 'rejected';
    /** @var string Temporary problem: retry with backoff. */
    public const TRANSIENT = 'transient';

    /**
     * Constructor.
     *
     * @param string $outcome
     * @param string|null $providermsgid
     * @param string|null $providercost
     * @param string $error
     */
    public function __construct(
        /** @var string Outcome. */
        public readonly string $outcome,
        /** @var string|null Provider message id. */
        public readonly ?string $providermsgid = null,
        /** @var string|null Cost reported by the provider. */
        public readonly ?string $providercost = null,
        /** @var string Error description. */
        public readonly string $error = '',
    ) {
    }

    /**
     * Accepted.
     *
     * @param string $id
     * @param string|null $cost
     * @return self
     */
    public static function accepted(string $id, ?string $cost = null): self {
        return new self(self::ACCEPTED, $id, $cost);
    }

    /**
     * Rejected.
     *
     * @param string $error
     * @return self
     */
    public static function rejected(string $error): self {
        return new self(self::REJECTED, null, null, $error);
    }

    /**
     * Transient failure.
     *
     * @param string $error
     * @return self
     */
    public static function transient(string $error): self {
        return new self(self::TRANSIENT, null, null, $error);
    }
}
