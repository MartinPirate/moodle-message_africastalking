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

namespace message_africastalking\local;

use message_africastalking\local\dlr\callback_controller;
use message_africastalking\local\outbox\status;
use message_africastalking\tests\test_helper;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/message/output/africastalking/message_output_africastalking.php');
require_once($CFG->dirroot . '/message/output/africastalking/tests/fixtures/test_helper.php');

/**
 * Delivery-report callback tests.
 *
 * @package    message_africastalking
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \message_africastalking\local\dlr\callback_controller
 * @covers \message_africastalking\local\dlr\handler
 */
#[\PHPUnit\Framework\Attributes\CoversClass(callback_controller::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\message_africastalking\local\dlr\handler::class)]
final class callback_controller_test extends \advanced_testcase {
    use test_helper;

    /** @var string Callback token used in the tests. */
    private const TOKEN = 'testtoken1234567890';

    /**
     * Send one SMS (and optionally WhatsApp) through the fake transport and return the rows.
     *
     * @param bool $whatsapp
     * @return \stdClass[]
     */
    private function sent_rows(bool $whatsapp = false): array {
        global $DB;
        $this->fake_transport();
        set_config('callbacktoken', self::TOKEN, 'message_africastalking');
        $user = $this->phone_user('+254712345678', true, $whatsapp);
        (new \message_output_africastalking())->send_message($this->eventdata($user));
        return array_values($DB->get_records('message_africastalking_out', ['userid' => $user->id], 'id ASC'));
    }

    /**
     * Africa's Talking "Success" marks the row delivered; a late "Sent" does not undo it.
     */
    public function test_africastalking_delivered_and_monotonic(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen($this->nairobi('2026-12-30 10:00'));
        [$row] = $this->sent_rows();
        $clock->bump(12);
        $controller = services::callback_controller();

        $params = ['id' => $row->providermsgid, 'status' => 'Success', 'phoneNumber' => '+254712345678',
            'networkCode' => '63902', 'retryCount' => '0'];
        [$code, $body] = $controller->handle(
            'POST',
            'africastalking_sms',
            self::TOKEN,
            $params,
            http_build_query($params),
            []
        );
        $this->assertSame(200, $code);
        $this->assertSame(['updated' => 1, 'ignored' => 0, 'unknown' => 0], json_decode($body, true));
        $updated = services::repository()->get((int) $row->id);
        $this->assertSame(status::DELIVERED, $updated->status);
        $this->assertEquals($clock->time(), $updated->timedelivered);

        // Out-of-order "Sent" and a later "Failed" are ignored: delivered is final.
        foreach (['Sent', 'Failed'] as $late) {
            [, $body] = $controller->handle(
                'POST',
                'africastalking_sms',
                self::TOKEN,
                ['id' => $row->providermsgid, 'status' => $late],
                '',
                []
            );
            $this->assertSame(1, json_decode($body, true)['ignored']);
        }
        $this->assertSame(status::DELIVERED, services::repository()->get((int) $row->id)->status);

        // Unknown message ids are counted, not errors.
        [, $body] = $controller->handle(
            'POST',
            'africastalking_sms',
            self::TOKEN,
            ['id' => 'ATXid_nope', 'status' => 'Success'],
            '',
            []
        );
        $this->assertSame(1, json_decode($body, true)['unknown']);
    }

    /**
     * Failure reason is stored.
     */
    public function test_africastalking_failed(): void {
        $this->resetAfterTest();
        [$row] = $this->sent_rows();
        services::callback_controller()->handle(
            'POST',
            'africastalking_sms',
            self::TOKEN,
            ['id' => $row->providermsgid, 'status' => 'Failed', 'failureReason' => 'UserInBlacklist'],
            '',
            []
        );
        $updated = services::repository()->get((int) $row->id);
        $this->assertSame(status::FAILED, $updated->status);
        $this->assertSame('UserInBlacklist', $updated->lasterror);
    }

    /**
     * Bad or missing token: 403 and nothing changes. A report cannot touch another provider's rows.
     */
    public function test_authentication(): void {
        $this->resetAfterTest();
        [$row] = $this->sent_rows();
        $controller = services::callback_controller();
        $params = ['id' => $row->providermsgid, 'status' => 'Success'];
        $this->assertSame(403, $controller->handle('POST', 'africastalking_sms', 'wrong', $params, '', [])[0]);
        $this->assertSame(403, $controller->handle('POST', 'africastalking_sms', '', $params, '', [])[0]);
        $this->assertSame(404, $controller->handle('POST', 'nosuchprovider', self::TOKEN, $params, '', [])[0]);
        $this->assertSame(status::SENT, services::repository()->get((int) $row->id)->status);

        // Same id reported by the WhatsApp provider: unknown, the SMS row is untouched.
        [, $body] = $controller->handle(
            'POST',
            'africastalking_whatsapp',
            self::TOKEN,
            [],
            json_encode(['messageId' => $row->providermsgid, 'status' => 'Delivered']),
            []
        );
        $this->assertSame(1, json_decode($body, true)['unknown']);
        $this->assertSame(status::SENT, services::repository()->get((int) $row->id)->status);
    }

    /**
     * Meta webhook: signature check, status mapping, and the GET verification handshake.
     */
    public function test_meta_webhook(): void {
        $this->resetAfterTest();
        set_config('meta_appsecret', 'appsecret', 'message_africastalking');
        set_config('meta_verifytoken', 'verifyme', 'message_africastalking');
        [, $wa] = $this->sent_rows(true);
        $controller = services::callback_controller();

        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => [
            'statuses' => [['id' => $wa->providermsgid, 'status' => 'read', 'recipient_id' => '254712345678']],
        ]]]]]]);
        $badsig = ['x-hub-signature-256' => 'sha256=' . hash_hmac('sha256', $body, 'wrong')];
        $this->assertSame(403, $controller->handle('POST', 'meta_whatsapp', self::TOKEN, [], $body, $badsig)[0]);
        $this->assertSame(status::SENT, services::repository()->get((int) $wa->id)->status);

        $goodsig = ['x-hub-signature-256' => 'sha256=' . hash_hmac('sha256', $body, 'appsecret')];
        [$code] = $controller->handle('POST', 'meta_whatsapp', self::TOKEN, [], $body, $goodsig);
        $this->assertSame(200, $code);
        $this->assertSame(status::DELIVERED, services::repository()->get((int) $wa->id)->status, '"read" counts as delivered');

        [$code, $challenge] = $controller->handle(
            'GET',
            'meta_whatsapp',
            self::TOKEN,
            ['hub_mode' => 'subscribe', 'hub_verify_token' => 'verifyme', 'hub_challenge' => '1158201444'],
            '',
            []
        );
        $this->assertSame([200, '1158201444'], [$code, $challenge]);
        [, $nochallenge] = $controller->handle(
            'GET',
            'meta_whatsapp',
            self::TOKEN,
            ['hub_mode' => 'subscribe', 'hub_verify_token' => 'nope', 'hub_challenge' => '1158201444'],
            '',
            []
        );
        $this->assertSame('OK', $nochallenge);
    }

    /**
     * Oversized bodies are refused.
     */
    public function test_payload_too_large(): void {
        $this->resetAfterTest();
        set_config('callbacktoken', self::TOKEN, 'message_africastalking');
        $big = str_repeat('a', callback_controller::MAX_BODY + 1);
        $this->assertSame(413, services::callback_controller()->handle('POST', 'meta_whatsapp', self::TOKEN, [], $big, [])[0]);
    }
}
