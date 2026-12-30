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
use message_africastalking\local\provider\simulatable;

/**
 * Simulator ("log only") transport: never touches the network.
 *
 * It still builds the provider's real request (so a broken payload shows up in simulator mode)
 * and runs a faked provider answer through the provider's real parser. Outcomes are
 * deterministic so demos and tests are repeatable:
 *
 * - number ending in 000: rejected by the provider (invalid number);
 * - number ending in 88: transient failure every time (shows retries with backoff, then failed);
 * - number ending in 9: accepted, the later delivery report says failed (absent subscriber);
 * - anything else: accepted, delivered.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class simulator_transport implements transport {
    /**
     * Outcome the simulator gives a send to this number.
     *
     * @param string $recipient E.164
     * @return string send_result outcome
     */
    public static function send_outcome(string $recipient): string {
        if (str_ends_with($recipient, '000')) {
            return send_result::REJECTED;
        }
        if (str_ends_with($recipient, '88')) {
            return send_result::TRANSIENT;
        }
        return send_result::ACCEPTED;
    }

    /**
     * Whether the simulated delivery report for this number says delivered.
     *
     * @param string $recipient
     * @return bool
     */
    public static function will_deliver(string $recipient): bool {
        return !str_ends_with($recipient, '9');
    }

    #[\Override]
    public function send(provider $provider, outbound_message $message): send_result {
        // Build the real request anyway: it validates the payload without sending it.
        $provider->build_request($message);
        if (!$provider instanceof simulatable) {
            return send_result::accepted('SIM-' . random_string(20));
        }
        $response = $provider->simulate_response($message, self::send_outcome($message->recipient));
        return $provider->parse_response($response);
    }

    #[\Override]
    public function is_simulated(): bool {
        return true;
    }
}
