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
 * One delivery status update parsed from a provider callback.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class delivery_report {
    /**
     * Constructor.
     *
     * @param string $providermsgid
     * @param string $status outbox status::SENT, DELIVERED or FAILED
     * @param string $reason Failure reason or raw provider status
     */
    public function __construct(
        /** @var string Provider message id. */
        public readonly string $providermsgid,
        /** @var string Mapped status. */
        public readonly string $status,
        /** @var string Reason. */
        public readonly string $reason = '',
    ) {
    }
}
