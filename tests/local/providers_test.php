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

use message_africastalking\local\http\response;
use message_africastalking\local\outbox\status;
use message_africastalking\local\provider\africastalking_sms;
use message_africastalking\local\provider\africastalking_whatsapp;
use message_africastalking\local\provider\meta_whatsapp;
use message_africastalking\local\provider\outbound_message;
use message_africastalking\local\provider\send_result;

#[\PHPUnit\Framework\Attributes\CoversClass(africastalking_sms::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(meta_whatsapp::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(africastalking_whatsapp::class)]
/**
 * Provider wire-format tests (request building and response parsing; no network).
 *
 * @package    message_africastalking
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \message_africastalking\local\provider\africastalking_sms
 * @covers \message_africastalking\local\provider\meta_whatsapp
 * @covers \message_africastalking\local\provider\africastalking_whatsapp
 */
final class providers_test extends \advanced_testcase {
    /**
     * Africa's Talking SMS request (sandbox vs production) and responses.
     */
    public function test_africastalking_sms(): void {
        $message = new outbound_message(1, '+254712345678', 'BUS101: Essay graded 72/100');
        $sandbox = new africastalking_sms('sandbox', 'key123', 'DEMOCOLLEGE', true);
        $request = $sandbox->build_request($message);
        $this->assertSame(africastalking_sms::URL_SANDBOX, $request->url);
        $this->assertSame('key123', $request->headers['apiKey']);
        $this->assertSame('application/json', $request->headers['Accept']);
        parse_str($request->body, $fields);
        $this->assertSame(['username' => 'sandbox', 'to' => '+254712345678',
            'message' => 'BUS101: Essay graded 72/100', 'from' => 'DEMOCOLLEGE'], $fields);
        $this->assertSame(
            africastalking_sms::URL_PRODUCTION,
            (new africastalking_sms('myapp', 'k', '', false))->build_request($message)->url
        );

        $ok = $sandbox->parse_response(new response(201, json_encode(['SMSMessageData' => [
            'Message' => 'Sent to 1/1 Total Cost: KES 0.8000',
            'Recipients' => [['statusCode' => 101, 'number' => '+254712345678', 'status' => 'Success',
                'cost' => 'KES 0.8000', 'messageId' => 'ATXid_abc']],
        ]])));
        $this->assertSame(
            [send_result::ACCEPTED, 'ATXid_abc', 'KES 0.8000'],
            [$ok->outcome, $ok->providermsgid, $ok->providercost]
        );

        $invalid = $sandbox->parse_response(new response(201, json_encode(['SMSMessageData' => [
            'Recipients' => [['statusCode' => 403, 'status' => 'InvalidPhoneNumber', 'messageId' => 'None']]]])));
        $this->assertSame(send_result::REJECTED, $invalid->outcome);
        $this->assertSame('403 InvalidPhoneNumber', $invalid->error);

        $balance = $sandbox->parse_response(new response(201, json_encode(['SMSMessageData' => [
            'Recipients' => [['statusCode' => 405, 'status' => 'InsufficientBalance']]]])));
        $this->assertSame(send_result::TRANSIENT, $balance->outcome);
        $this->assertSame(send_result::TRANSIENT, $sandbox->parse_response(new response(0, '', 'timeout'))->outcome);
        $this->assertSame(send_result::TRANSIENT, $sandbox->parse_response(new response(502, 'Bad gateway'))->outcome);
        $unauthorised = $sandbox->parse_response(new response(401, 'The supplied authentication is invalid'));
        $this->assertSame(send_result::REJECTED, $unauthorised->outcome);

        // Delivery reports (form-encoded).
        $reports = $sandbox->parse_delivery_reports(['id' => 'ATXid_abc', 'status' => 'Failed',
            'failureReason' => 'AbsentSubscriber'], '');
        $this->assertSame(status::FAILED, $reports[0]->status);
        $this->assertSame('AbsentSubscriber', $reports[0]->reason);
        $this->assertSame(status::SENT, $sandbox->parse_delivery_reports(['id' => 'x', 'status' => 'Buffered'], '')[0]->status);
        $this->assertSame([], $sandbox->parse_delivery_reports(['id' => 'x', 'status' => 'Weird'], ''));
        $this->assertSame([], $sandbox->parse_delivery_reports([], ''));
        $fromraw = $sandbox->parse_delivery_reports([], 'id=ATXid_raw&status=Success');
        $this->assertSame([status::DELIVERED, 'ATXid_raw'], [$fromraw[0]->status, $fromraw[0]->providermsgid]);
    }

    /**
     * Meta WhatsApp Cloud API request and error classification.
     */
    public function test_meta_whatsapp(): void {
        $provider = new meta_whatsapp('1234567890', 'token', 'v21.0', '');
        $request = $provider->build_request(new outbound_message(1, '+255754123456', 'Habari! Grade released 👏'));
        $this->assertSame('https://graph.facebook.com/v21.0/1234567890/messages', $request->url);
        $this->assertSame('Bearer token', $request->headers['Authorization']);
        $body = json_decode($request->body, true);
        $this->assertSame('whatsapp', $body['messaging_product']);
        $this->assertSame('255754123456', $body['to'], 'Graph API wants the number without +');
        $this->assertSame('Habari! Grade released 👏', $body['text']['body']);
        $this->assertSame('v21.0', basename(dirname(dirname(parse_url(
            (new meta_whatsapp('1', 't', 'bogus', ''))->build_request(new outbound_message(1, '+1', 'x'))->url,
            PHP_URL_PATH
        )))));

        $ok = $provider->parse_response(new response(200, json_encode(['messages' => [['id' => 'wamid.HBg']]])));
        $this->assertSame([send_result::ACCEPTED, 'wamid.HBg'], [$ok->outcome, $ok->providermsgid]);
        $window = $provider->parse_response(new response(400, json_encode(['error' => ['code' => 131047,
            'message' => 'Re-engagement message']])));
        $this->assertSame(send_result::REJECTED, $window->outcome);
        $this->assertStringContainsString('131047', $window->error);
        $this->assertSame(send_result::TRANSIENT, $provider->parse_response(new response(
            400,
            json_encode(['error' => ['code' => 130429, 'message' => 'Rate limit']])
        ))->outcome);
        $this->assertFalse((new meta_whatsapp('', '', 'v21.0', ''))->is_configured());
    }

    /**
     * Africa's Talking WhatsApp request and parsing.
     */
    public function test_africastalking_whatsapp(): void {
        $provider = new africastalking_whatsapp('myapp', 'key', '+254700000001');
        $request = $provider->build_request(new outbound_message(1, '+250788123456', 'Forum: new announcement'));
        $this->assertSame(africastalking_whatsapp::DEFAULT_URL, $request->url);
        $this->assertSame(['username' => 'myapp', 'waNumber' => '+254700000001', 'phoneNumber' => '+250788123456',
            'body' => ['message' => 'Forum: new announcement']], json_decode($request->body, true));
        $accepted = $provider->parse_response(new response(201, json_encode(['messageId' => 'ATWA_1'])));
        $this->assertSame('ATWA_1', $accepted->providermsgid);
        $this->assertSame(send_result::REJECTED, $provider->parse_response(new response(400, '{"errorMessage":"bad"}'))->outcome);
        $this->assertSame(send_result::TRANSIENT, $provider->parse_response(new response(503, ''))->outcome);
        $reports = $provider->parse_delivery_reports([], json_encode(['messageId' => 'ATWA_1', 'status' => 'Read']));
        $this->assertSame(status::DELIVERED, $reports[0]->status);
    }

    /**
     * The simulator's fake responses parse with the providers' real parsers.
     */
    public function test_simulated_wire_formats_round_trip(): void {
        $this->resetAfterTest();
        $message = new outbound_message(1, '+254712345678', 'x');
        foreach (
            [new africastalking_sms('sandbox', 'k', '', true), new meta_whatsapp('1', 't', 'v21.0', ''),
                new africastalking_whatsapp('u', 'k', '+254700000001')] as $provider
        ) {
            foreach ([send_result::ACCEPTED, send_result::REJECTED, send_result::TRANSIENT] as $outcome) {
                $result = $provider->parse_response($provider->simulate_response($message, $outcome));
                $this->assertSame($outcome, $result->outcome, $provider->get_name() . ' ' . $outcome);
            }
            foreach ([true => status::DELIVERED, false => status::FAILED] as $delivered => $expected) {
                [$params, $raw] = $provider->simulate_delivery_report('MSG1', '+254712345678', (bool) $delivered);
                $reports = $provider->parse_delivery_reports($params, $raw);
                $this->assertSame(['MSG1', $expected], [$reports[0]->providermsgid, $reports[0]->status], $provider->get_name());
            }
        }
    }
}
