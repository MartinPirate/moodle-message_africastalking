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

use message_africastalking\local\http\response;

/**
 * A provider that can fake its own wire responses for the simulator.
 *
 * The simulator feeds these fake responses and callbacks through the provider's real parsers,
 * so simulator mode exercises the same code as live mode, minus the network.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface simulatable {
    /**
     * Response the real API would give.
     *
     * @param outbound_message $message
     * @param string $outcome send_result::ACCEPTED, REJECTED or TRANSIENT
     * @return response
     */
    public function simulate_response(outbound_message $message, string $outcome): response;

    /**
     * Delivery-report callback the real API would send.
     *
     * @param string $providermsgid
     * @param string $recipient
     * @param bool $delivered
     * @return array{0: array, 1: string} [form params, raw body]
     */
    public function simulate_delivery_report(string $providermsgid, string $recipient, bool $delivered): array;
}
