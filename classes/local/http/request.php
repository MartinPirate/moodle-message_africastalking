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

namespace message_africastalking\local\http;

/**
 * An outgoing HTTP request built by a provider.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class request {
    /**
     * Constructor.
     *
     * @param string $method
     * @param string $url
     * @param array $headers
     * @param string $body
     */
    public function __construct(
        /** @var string HTTP method. */
        public readonly string $method,
        /** @var string URL. */
        public readonly string $url,
        /** @var array<string, string> Headers. */
        public readonly array $headers,
        /** @var string Body. */
        public readonly string $body,
    ) {
    }
}
