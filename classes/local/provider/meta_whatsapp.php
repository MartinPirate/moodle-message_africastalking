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
 * WhatsApp through the Meta WhatsApp Cloud API (Graph API).
 *
 * Send: POST https://graph.facebook.com/{version}/{phone-number-id}/messages with a Bearer token
 * and {"messaging_product":"whatsapp","to":"2547...","type":"text","text":{"body":"..."}}.
 * Answer: {"messages":[{"id":"wamid..."}]} or {"error":{"code":...,"message":...}}.
 * Status webhook: entry[].changes[].value.statuses[].{id, status, errors[]}, signed with
 * X-Hub-Signature-256 (HMAC-SHA256 of the body with the app secret).
 *
 * Note: outside the 24-hour customer-service window Meta only delivers approved template
 * messages (error 131047). Use templates for business-initiated notifications in production.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class meta_whatsapp implements provider, simulatable {
    /** @var int[] Graph error codes worth retrying: rate limits and temporary errors. */
    private const TRANSIENT_CODES = [1, 2, 4, 80007, 130429, 131000, 131016, 131048, 131056, 133004];

    /**
     * Constructor.
     *
     * @param string $phonenumberid WhatsApp Business phone number id
     * @param string $accesstoken System user access token
     * @param string $apiversion Graph API version, for example v21.0
     * @param string $appsecret App secret for webhook signatures ('' = do not check)
     */
    public function __construct(
        /** @var string Phone number id. */
        private readonly string $phonenumberid,
        /** @var string Access token. */
        private readonly string $accesstoken,
        /** @var string Graph API version. */
        private readonly string $apiversion,
        /** @var string App secret. */
        private readonly string $appsecret,
    ) {
    }

    #[\Override]
    public function get_name(): string {
        return 'meta_whatsapp';
    }

    #[\Override]
    public function get_channel(): string {
        return config::CHANNEL_WHATSAPP;
    }

    #[\Override]
    public function is_configured(): bool {
        return $this->phonenumberid !== '' && $this->accesstoken !== '';
    }

    #[\Override]
    public function build_request(outbound_message $message): request {
        $version = preg_match('/^v\d+\.\d+$/', $this->apiversion) ? $this->apiversion : 'v21.0';
        $url = 'https://graph.facebook.com/' . $version . '/' . rawurlencode($this->phonenumberid) . '/messages';
        $body = json_encode([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => ltrim($message->recipient, '+'),
            'type' => 'text',
            'text' => ['preview_url' => true, 'body' => $message->body],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return new request('POST', $url, [
            'Authorization' => 'Bearer ' . $this->accesstoken,
            'Content-Type' => 'application/json',
        ], $body);
    }

    #[\Override]
    public function parse_response(response $response): send_result {
        if ($response->status === 0) {
            return send_result::transient('Network error: ' . $response->error);
        }
        $data = $response->json();
        if ($response->status >= 200 && $response->status < 300 && !empty($data['messages'][0]['id'])) {
            return send_result::accepted((string) $data['messages'][0]['id']);
        }
        $code = (int) ($data['error']['code'] ?? 0);
        $message = (string) ($data['error']['message'] ?? ('HTTP ' . $response->status));
        $error = \core_text::substr(($code ? $code . ' ' : '') . $message, 0, 200);
        if ($response->status >= 500 || $response->status === 429 || in_array($code, self::TRANSIENT_CODES, true)) {
            return send_result::transient($error);
        }
        return send_result::rejected($error);
    }

    #[\Override]
    public function authenticate_callback(array $headers, string $rawbody): bool {
        if ($this->appsecret === '') {
            return true;
        }
        $signature = $headers['x-hub-signature-256'] ?? '';
        $expected = 'sha256=' . hash_hmac('sha256', $rawbody, $this->appsecret);
        return $signature !== '' && hash_equals($expected, $signature);
    }

    #[\Override]
    public function parse_delivery_reports(array $params, string $rawbody): array {
        $data = json_decode($rawbody, true);
        if (!is_array($data)) {
            return [];
        }
        $reports = [];
        foreach ($data['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                foreach ($change['value']['statuses'] ?? [] as $update) {
                    $id = (string) ($update['id'] ?? '');
                    $mapped = match ((string) ($update['status'] ?? '')) {
                        'delivered', 'read' => status::DELIVERED,
                        'failed' => status::FAILED,
                        'sent' => status::SENT,
                        default => null,
                    };
                    if ($id === '' || strlen($id) > 255 || $mapped === null) {
                        continue;
                    }
                    $error = $update['errors'][0] ?? [];
                    $reason = $error ? trim(($error['code'] ?? '') . ' ' . ($error['title'] ?? '')) : (string) $update['status'];
                    $reports[] = new delivery_report($id, $mapped, \core_text::substr($reason, 0, 200));
                }
            }
        }
        return $reports;
    }

    #[\Override]
    public function simulate_response(outbound_message $message, string $outcome): response {
        return match ($outcome) {
            send_result::ACCEPTED => new response(200, json_encode([
                'messaging_product' => 'whatsapp',
                'contacts' => [['input' => ltrim($message->recipient, '+'), 'wa_id' => ltrim($message->recipient, '+')]],
                'messages' => [['id' => 'wamid.SIM' . random_string(24)]],
            ])),
            send_result::TRANSIENT => new response(429, json_encode(['error' => [
                'code' => 130429, 'message' => 'Rate limit hit (simulated)',
            ]])),
            default => new response(400, json_encode(['error' => [
                'code' => 131026, 'message' => 'Message undeliverable: number is not on WhatsApp (simulated)',
            ]])),
        };
    }

    #[\Override]
    public function simulate_delivery_report(string $providermsgid, string $recipient, bool $delivered): array {
        $status = ['id' => $providermsgid, 'status' => $delivered ? 'delivered' : 'failed',
            'timestamp' => (string) time(), 'recipient_id' => ltrim($recipient, '+')];
        if (!$delivered) {
            $status['errors'] = [['code' => 131026, 'title' => 'Message undeliverable']];
        }
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [[
            'id' => 'SIMULATED', 'changes' => [['field' => 'messages', 'value' => [
                'messaging_product' => 'whatsapp', 'statuses' => [$status],
            ]]],
        ]]]);
        return [[], $body];
    }
}
