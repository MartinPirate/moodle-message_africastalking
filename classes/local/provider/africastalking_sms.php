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
 * Africa's Talking SMS (Messaging API v1), sandbox or production.
 *
 * Send: POST {base}/version1/messaging, form fields username, to, message, from; header apiKey.
 * Answer: SMSMessageData.Recipients[].{statusCode, status, cost, messageId}.
 * Delivery report callback: form fields id, status, phoneNumber, networkCode, failureReason, retryCount.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class africastalking_sms implements provider, simulatable {
    /** @var string Production endpoint. */
    public const URL_PRODUCTION = 'https://api.africastalking.com/version1/messaging';
    /** @var string Sandbox endpoint. */
    public const URL_SANDBOX = 'https://api.sandbox.africastalking.com/version1/messaging';

    /** @var int[] Recipient status codes meaning "accepted": Processed, Sent, Queued. */
    private const ACCEPTED = [100, 101, 102];
    /** @var int[] Codes worth retrying: InsufficientBalance, InternalServerError, GatewayError. */
    private const TRANSIENT = [405, 500, 501];

    /**
     * Constructor.
     *
     * @param string $username Africa's Talking app username ("sandbox" in the sandbox)
     * @param string $apikey
     * @param string $senderid Alphanumeric sender id or shortcode ('' = AT default)
     * @param bool $sandbox
     */
    public function __construct(
        /** @var string Username. */
        private readonly string $username,
        /** @var string API key. */
        private readonly string $apikey,
        /** @var string Sender id. */
        private readonly string $senderid,
        /** @var bool Sandbox environment. */
        private readonly bool $sandbox,
    ) {
    }

    #[\Override]
    public function get_name(): string {
        return 'africastalking_sms';
    }

    #[\Override]
    public function get_channel(): string {
        return config::CHANNEL_SMS;
    }

    #[\Override]
    public function is_configured(): bool {
        return $this->username !== '' && $this->apikey !== '';
    }

    #[\Override]
    public function build_request(outbound_message $message): request {
        $fields = [
            'username' => $this->username,
            'to' => $message->recipient,
            'message' => $message->body,
        ];
        if ($this->senderid !== '') {
            $fields['from'] = $this->senderid;
        }
        return new request('POST', $this->sandbox ? self::URL_SANDBOX : self::URL_PRODUCTION, [
            'apiKey' => $this->apikey,
            'Accept' => 'application/json',
            'Content-Type' => 'application/x-www-form-urlencoded',
        ], http_build_query($fields, '', '&'));
    }

    #[\Override]
    public function parse_response(response $response): send_result {
        if ($response->status === 0 || $response->status >= 500) {
            return send_result::transient('HTTP ' . $response->status . ($response->error ? ': ' . $response->error : ''));
        }
        if ($response->status === 401 || $response->status === 403) {
            return send_result::rejected('HTTP ' . $response->status . ': authentication failed (check username and API key)');
        }
        $recipient = $response->json()['SMSMessageData']['Recipients'][0] ?? null;
        if (!is_array($recipient)) {
            $message = $response->json()['SMSMessageData']['Message'] ?? trim(strip_tags($response->body));
            return send_result::rejected('HTTP ' . $response->status . ': ' . \core_text::substr((string) $message, 0, 200));
        }
        $code = (int) ($recipient['statusCode'] ?? 0);
        $label = (string) ($recipient['status'] ?? '');
        if (in_array($code, self::ACCEPTED, true) && !empty($recipient['messageId'])) {
            return send_result::accepted(
                (string) $recipient['messageId'],
                isset($recipient['cost']) ? (string) $recipient['cost'] : null
            );
        }
        if (in_array($code, self::TRANSIENT, true)) {
            return send_result::transient($code . ' ' . $label);
        }
        return send_result::rejected($code . ' ' . $label);
    }

    #[\Override]
    public function authenticate_callback(array $headers, string $rawbody): bool {
        // Africa's Talking does not sign callbacks; the secret URL token is the authentication.
        return true;
    }

    #[\Override]
    public function parse_delivery_reports(array $params, string $rawbody): array {
        if (empty($params['id']) && $rawbody !== '' && str_contains($rawbody, '=')) {
            parse_str($rawbody, $params);
        }
        $id = clean_param((string) ($params['id'] ?? ''), PARAM_RAW_TRIMMED);
        if ($id === '' || strlen($id) > 255) {
            return [];
        }
        $raw = (string) ($params['status'] ?? '');
        $mapped = match ($raw) {
            'Success' => status::DELIVERED,
            'Failed', 'Rejected' => status::FAILED,
            'Sent', 'Submitted', 'Buffered' => status::SENT,
            default => null,
        };
        if ($mapped === null) {
            return [];
        }
        $reason = clean_param((string) ($params['failureReason'] ?? ''), PARAM_ALPHANUMEXT);
        return [new delivery_report($id, $mapped, $reason !== '' ? $reason : $raw)];
    }

    #[\Override]
    public function simulate_response(outbound_message $message, string $outcome): response {
        if ($outcome === send_result::TRANSIENT) {
            return new response(0, '', 'Simulated network timeout');
        }
        $recipient = $outcome === send_result::ACCEPTED
            ? ['statusCode' => 101, 'number' => $message->recipient, 'status' => 'Success',
                'cost' => 'KES 0.8000', 'messageId' => 'ATXid_sim' . random_string(20)]
            : ['statusCode' => 403, 'number' => $message->recipient, 'status' => 'InvalidPhoneNumber',
                'cost' => '0', 'messageId' => 'None'];
        return new response(201, json_encode(['SMSMessageData' => [
            'Message' => $outcome === send_result::ACCEPTED ? 'Sent to 1/1 Total Cost: KES 0.8000' : 'Sent to 0/1 Total Cost: 0',
            'Recipients' => [$recipient],
        ]]));
    }

    #[\Override]
    public function simulate_delivery_report(string $providermsgid, string $recipient, bool $delivered): array {
        $params = [
            'id' => $providermsgid,
            'status' => $delivered ? 'Success' : 'Failed',
            'phoneNumber' => $recipient,
            'networkCode' => '63902',
            'retryCount' => '0',
        ];
        if (!$delivered) {
            $params['failureReason'] = 'AbsentSubscriber';
        }
        return [$params, http_build_query($params, '', '&')];
    }
}
