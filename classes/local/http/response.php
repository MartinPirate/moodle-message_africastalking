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
 * An HTTP response (status 0 = network error, no response).
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class response {
    /**
     * Constructor.
     *
     * @param int $status
     * @param string $body
     * @param string $error Network error, if any
     */
    public function __construct(
        /** @var int HTTP status. */
        public readonly int $status,
        /** @var string Body. */
        public readonly string $body,
        /** @var string Network error. */
        public readonly string $error = '',
    ) {
    }

    /**
     * Body decoded as JSON (empty array if not JSON).
     *
     * @return array
     */
    public function json(): array {
        $data = json_decode($this->body, true);
        return is_array($data) ? $data : [];
    }
}
