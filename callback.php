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

/**
 * Delivery-report callback endpoint for Africa's Talking and Meta WhatsApp.
 *
 * URL: /message/output/africastalking/callback.php?provider=<name>&token=<secret>
 * (shown on the plugin settings page).
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing -- Server-to-server callback, authenticated by a secret token.
define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

// Resolve config.php also when the plugin is a symlinked dev checkout (__DIR__ is then the real path).
require(is_file(__DIR__ . '/../../../config.php') ? __DIR__ . '/../../../config.php'
    : dirname($_SERVER['SCRIPT_FILENAME'], 4) . '/config.php');

$provider = optional_param('provider', '', PARAM_ALPHANUMEXT);
$token = optional_param('token', '', PARAM_ALPHANUM);
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

$rawbody = '';
if ($method === 'POST') {
    $rawbody = (string) file_get_contents(
        'php://input',
        false,
        null,
        0,
        \message_africastalking\local\dlr\callback_controller::MAX_BODY + 1
    );
}
$headers = [];
foreach ($_SERVER as $key => $value) {
    if (str_starts_with($key, 'HTTP_')) {
        $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string) $value;
    }
}
// Raw form fields: provider parsers validate and clean each value they use.
$params = $method === 'POST' ? $_POST : $_GET; // phpcs:ignore moodle.Security.SuperGlobals

[$code, $body] = \message_africastalking\local\services::callback_controller()->handle(
    $method,
    $provider,
    $token,
    $params,
    $rawbody,
    $headers
);

http_response_code($code);
header('Content-Type: text/plain; charset=utf-8');
echo $body;
