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

use message_africastalking\local\http\client;
use message_africastalking\local\provider\outbound_message;
use message_africastalking\local\provider\provider;
use message_africastalking\local\provider\send_result;

/**
 * Live transport: the provider's request goes over HTTP.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class http_transport implements transport {
    /**
     * Constructor.
     *
     * @param client $client
     */
    public function __construct(
        /** @var client HTTP client. */
        private readonly client $client,
    ) {
    }

    #[\Override]
    public function send(provider $provider, outbound_message $message): send_result {
        if (!$provider->is_configured()) {
            return send_result::rejected(
                get_string('error:providernotconfigured', 'message_africastalking', $provider->get_name())
            );
        }
        return $provider->parse_response($this->client->send($provider->build_request($message)));
    }

    #[\Override]
    public function is_simulated(): bool {
        return false;
    }
}
