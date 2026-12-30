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

namespace message_africastalking\tests;

use message_africastalking\local\provider\outbound_message;
use message_africastalking\local\provider\provider;
use message_africastalking\local\provider\send_result;
use message_africastalking\local\transport\transport;

/**
 * Test transport: records every send and answers from a script of results.
 *
 * @package    message_africastalking
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class fake_transport implements transport {
    /** @var array<int, array{provider: string, message: outbound_message}> Sends. */
    public array $sent = [];
    /** @var send_result[] Results to return, in order (then the default). */
    public array $script = [];
    /** @var int Counter for generated ids. */
    private int $counter = 0;

    #[\Override]
    public function send(provider $provider, outbound_message $message): send_result {
        // The real request must always build.
        $provider->build_request($message);
        $this->sent[] = ['provider' => $provider->get_name(), 'message' => $message];
        if ($this->script) {
            return array_shift($this->script);
        }
        return send_result::accepted('FAKE-' . (++$this->counter), 'KES 0.8000');
    }

    #[\Override]
    public function is_simulated(): bool {
        return false;
    }
}
