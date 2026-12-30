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

namespace message_africastalking;

use message_africastalking\local\config;
use message_africastalking\local\http\client;
use message_africastalking\local\http\curl_client;
use message_africastalking\local\transport\http_transport;
use message_africastalking\local\transport\simulator_transport;
use message_africastalking\local\transport\transport;

/**
 * Hook callbacks.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * Bind the plugin's interfaces in Moodle's DI container.
     *
     * @param \core\hook\di_configuration $hook
     */
    public static function provide_di_configuration(\core\hook\di_configuration $hook): void {
        $hook->add_definition(client::class, fn(): client => new curl_client());
        $hook->add_definition(transport::class, function (): transport {
            // Simulator unless an admin explicitly switched to live mode.
            return (new config())->is_simulator()
                ? new simulator_transport()
                : new http_transport(\core\di::get(client::class));
        });
    }
}
