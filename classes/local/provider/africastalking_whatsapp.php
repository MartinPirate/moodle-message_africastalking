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

use message_africastalking\local\config;
use message_africastalking\local\http\request;
use message_africastalking\local\http\response;
use message_africastalking\local\outbox\status;

/**
 * WhatsApp through Africa's Talking (Chat API).
 *
 * Send: POST {endpoint} with header apiKey and JSON {username, waNumber, phoneNumber, body: {message}}.
 * The endpoint is a setting, because Africa's Talking publishes the WhatsApp product per account;
 * check the request shape against your account's current documentation before going live.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class africastalking_whatsapp implements provider, simulatable {
    /** @var string Default endpoint. */
    public const DEFAULT_URL = 'https://chat.africastalking.com/whatsapp/message/send';

    /**
     * Constructor.
     *
     * @param string $username
     * @param string $apikey
     * @param string $wanumber Business WhatsApp number (E.164)
     * @param string $endpoint
     */
    public function __construct(
        /** @var string Username. */
        private readonly string $username,
        /** @var string API key. */
        private readonly string $apikey,
        /** @var string WhatsApp business number. */
        private readonly string $wanumber,
        /** @var string Endpoint URL. */
        private readonly string $endpoint = self::DEFAULT_URL,
    ) {
    }

    #[\Override]
    public function get_name(): string {
        return 'africastalking_whatsapp';
    }

    #[\Override]
    public function get_channel(): string {
        return config::CHANNEL_WHATSAPP;
    }

    #[\Override]
    public function is_configured(): bool {
        return $this->username !== '' && $this->apikey !== '' && $this->wanumber !== '';
    }

    #[\Override]
    public function build_request(outbound_message $message): request {
        return new request('POST', $this->endpoint !== '' ? $this->endpoint : self::DEFAULT_URL, [
            'apiKey' => $this->apikey,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ], json_encode([
            'username' => $this->username,
            'waNumber' => $this->wanumber,
            'phoneNumber' => $message->recipient,
            'body' => ['message' => $message->body],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    #[\Override]
    public function parse_response(response $response): send_result {
        if ($response->status === 0 || $response->status >= 500 || $response->status === 429) {
            return send_result::transient('HTTP ' . $response->status . ($response->error ? ': ' . $response->error : ''));
        }
        $data = $response->json();
        $id = $data['messageId'] ?? $data['data']['messageId'] ?? $data['id'] ?? null;
        if ($response->status >= 200 && $response->status < 300 && is_string($id) && $id !== '') {
            return send_result::accepted($id);
        }
        $error = (string) ($data['errorMessage'] ?? $data['message'] ?? $data['description'] ?? ('HTTP ' . $response->status));
        return send_result::rejected(\core_text::substr($error, 0, 200));
    }

    #[\Override]
    public function authenticate_callback(array $headers, string $rawbody): bool {
        return true;
    }

    #[\Override]
    public function parse_delivery_reports(array $params, string $rawbody): array {
        $data = json_decode($rawbody, true);
        if (!is_array($data)) {
            $data = $params;
        }
        $id = (string) ($data['messageId'] ?? $data['id'] ?? '');
        $mapped = match (strtolower((string) ($data['status'] ?? ''))) {
            'delivered', 'read', 'success' => status::DELIVERED,
            'failed', 'rejected', 'undelivered' => status::FAILED,
            'sent', 'queued', 'submitted' => status::SENT,
            default => null,
        };
        if ($id === '' || strlen($id) > 255 || $mapped === null) {
            return [];
        }
        $reason = clean_param((string) ($data['failureReason'] ?? $data['status']), PARAM_TEXT);
        return [new delivery_report($id, $mapped, \core_text::substr($reason, 0, 200))];
    }

    #[\Override]
    public function simulate_response(outbound_message $message, string $outcome): response {
        return match ($outcome) {
            send_result::ACCEPTED => new response(201, json_encode(['status' => 'Success',
                'messageId' => 'ATWA_sim' . random_string(20)])),
            send_result::TRANSIENT => new response(503, '', 'Service unavailable (simulated)'),
            default => new response(400, json_encode(['status' => 'Failed',
                'errorMessage' => 'Recipient is not on WhatsApp (simulated)'])),
        };
    }

    #[\Override]
    public function simulate_delivery_report(string $providermsgid, string $recipient, bool $delivered): array {
        $payload = ['messageId' => $providermsgid, 'phoneNumber' => $recipient,
            'status' => $delivered ? 'Delivered' : 'Failed'];
        if (!$delivered) {
            $payload['failureReason'] = 'UserNotOnWhatsApp';
        }
        return [[], json_encode($payload)];
    }
}
