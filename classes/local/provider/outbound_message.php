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
 * A message ready to be handed to a provider.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class outbound_message {
    /**
     * Constructor.
     *
     * @param int $outboxid
     * @param string $recipient E.164
     * @param string $body
     */
    public function __construct(
        /** @var int Outbox row id. */
        public readonly int $outboxid,
        /** @var string E.164 recipient. */
        public readonly string $recipient,
        /** @var string Text. */
        public readonly string $body,
    ) {
    }
}
