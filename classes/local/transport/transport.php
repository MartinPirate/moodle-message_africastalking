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

namespace message_africastalking\local\transport;

use message_africastalking\local\provider\outbound_message;
use message_africastalking\local\provider\provider;
use message_africastalking\local\provider\send_result;

/**
 * Hands a message to a provider: over the network (live) or not at all (simulator).
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface transport {
    /**
     * Send one message.
     *
     * @param provider $provider
     * @param outbound_message $message
     * @return send_result
     */
    public function send(provider $provider, outbound_message $message): send_result;

    /**
     * Whether this transport only simulates (outbox rows are flagged so).
     *
     * @return bool
     */
    public function is_simulated(): bool;
}
