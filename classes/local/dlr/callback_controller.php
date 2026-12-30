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

namespace message_africastalking\local\dlr;

use message_africastalking\local\config;
use message_africastalking\local\provider\registry;

/**
 * Delivery-report endpoint logic (callback.php is a thin wrapper around this, so it can be tested).
 *
 * Authentication: a secret token in the callback URL (compared in constant time), plus the
 * provider's own signature check where it has one (Meta's X-Hub-Signature-256).
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class callback_controller {
    /** @var int Largest callback body accepted (bytes). */
    public const MAX_BODY = 256 * 1024;

    /**
     * Constructor.
     *
     * @param config $config
     * @param registry $registry
     * @param handler $handler
     */
    public function __construct(
        /** @var config Settings. */
        private readonly config $config,
        /** @var registry Providers. */
        private readonly registry $registry,
        /** @var handler Delivery report handler. */
        private readonly handler $handler,
    ) {
    }

    /**
     * Handle one callback request.
     *
     * @param string $method GET or POST
     * @param string $providername
     * @param string $token Token from the URL
     * @param array $params Query + form parameters
     * @param string $rawbody
     * @param array $headers Header name (lower case) => value
     * @return array{0: int, 1: string} [HTTP status, body]
     */
    public function handle(
        string $method,
        string $providername,
        string $token,
        array $params,
        string $rawbody,
        array $headers
    ): array {
        $expected = $this->config->callback_token();
        if ($expected === '' || $token === '' || !hash_equals($expected, $token)) {
            $this->log_failure('bad token', $providername);
            return [403, 'Forbidden'];
        }
        $provider = $this->registry->get($providername);
        if ($provider === null) {
            return [404, 'Unknown provider'];
        }

        // Meta webhook verification handshake (GET with hub.mode=subscribe).
        if ($method === 'GET') {
            $mode = (string) ($params['hub_mode'] ?? '');
            $verify = (string) ($params['hub_verify_token'] ?? '');
            $verifytoken = $this->config->get('meta_verifytoken');
            if ($mode === 'subscribe' && $verifytoken !== '' && hash_equals($verifytoken, $verify)) {
                return [200, clean_param((string) ($params['hub_challenge'] ?? ''), PARAM_ALPHANUMEXT)];
            }
            return [200, 'OK'];
        }

        if (strlen($rawbody) > self::MAX_BODY) {
            return [413, 'Payload too large'];
        }
        if (!$provider->authenticate_callback($headers, $rawbody)) {
            $this->log_failure('bad signature', $providername);
            return [403, 'Forbidden'];
        }
        $counts = $this->handler->apply($provider->get_name(), $provider->parse_delivery_reports($params, $rawbody));
        return [200, json_encode($counts)];
    }

    /**
     * Log a rejected callback without the token.
     *
     * @param string $why
     * @param string $provider
     */
    private function log_failure(string $why, string $provider): void {
        $ip = getremoteaddr() ?: 'unknown';
        // Server-to-server endpoint without a session: the web server log is where ops look.
        error_log( // phpcs:ignore moodle.PHP.ForbiddenFunctions.FoundWithAlternative
            'message_africastalking: rejected delivery-report callback (' . $why . ') for provider "'
            . clean_param($provider, PARAM_ALPHANUMEXT) . '" from ' . $ip
        );
    }
}
