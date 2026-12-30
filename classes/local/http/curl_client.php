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
 * HTTP client on top of Moodle's curl wrapper (respects proxy settings and the curl security helper).
 *
 * Used only in live mode.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class curl_client implements client {
    /** @var int Request timeout in seconds: notifications must never hang a page. */
    private const TIMEOUT = 10;

    #[\Override]
    public function send(request $request): response {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $curl = new \curl();
        $headers = [];
        foreach ($request->headers as $name => $value) {
            $headers[] = $name . ': ' . $value;
        }
        $curl->setHeader($headers);
        $options = ['CURLOPT_TIMEOUT' => self::TIMEOUT, 'CURLOPT_CONNECTTIMEOUT' => 5];
        $body = $request->method === 'POST'
            ? $curl->post($request->url, $request->body, $options)
            : $curl->get($request->url, [], $options);
        $info = $curl->get_info();
        $error = $curl->get_errno() ? $curl->error : '';
        return new response((int) ($info['http_code'] ?? 0), (string) $body, (string) $error);
    }
}
