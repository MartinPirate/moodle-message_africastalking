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

use message_africastalking\local\http\request;
use message_africastalking\local\http\response;

/**
 * A messaging provider: knows its wire format, never sends anything itself.
 *
 * Providers build requests and parse responses and callbacks. A transport decides whether the
 * request really goes over the network (live) or not (simulator), so every provider can be tested
 * and demonstrated without credentials.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface provider {
    /**
     * Unique provider name, stored in the outbox.
     *
     * @return string
     */
    public function get_name(): string;

    /**
     * Channel served: config::CHANNEL_SMS or config::CHANNEL_WHATSAPP.
     *
     * @return string
     */
    public function get_channel(): string;

    /**
     * Whether the credentials needed for live mode are set.
     *
     * @return bool
     */
    public function is_configured(): bool;

    /**
     * Build the HTTP request that sends a message.
     *
     * @param outbound_message $message
     * @return request
     */
    public function build_request(outbound_message $message): request;

    /**
     * Interpret the provider's answer.
     *
     * @param response $response
     * @return send_result
     */
    public function parse_response(response $response): send_result;

    /**
     * Check that a callback really comes from the provider (signature), beyond the URL token.
     *
     * @param array $headers Header name (lower case) => value
     * @param string $rawbody
     * @return bool
     */
    public function authenticate_callback(array $headers, string $rawbody): bool;

    /**
     * Parse a delivery-report callback.
     *
     * @param array $params Form/query parameters
     * @param string $rawbody Raw request body
     * @return delivery_report[]
     */
    public function parse_delivery_reports(array $params, string $rawbody): array;
}
