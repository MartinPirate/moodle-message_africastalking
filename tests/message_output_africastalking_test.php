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

namespace message_africastalking;

use message_africastalking\local\outbox\repository;
use message_africastalking\local\outbox\status;
use message_africastalking\local\provider\send_result;
use message_africastalking\local\recipient_preferences;
use message_africastalking\tests\test_helper;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/message/output/africastalking/message_output_africastalking.php');
require_once($CFG->dirroot . '/message/output/africastalking/tests/fixtures/test_helper.php');

/**
 * Processor tests: send_message through a fake transport, and through Moodle's real messaging stack.
 *
 * @package    message_africastalking
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \message_output_africastalking
 * @covers \message_africastalking\local\dispatcher
 * @covers \message_africastalking\local\delivery
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\message_output_africastalking::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\message_africastalking\local\dispatcher::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\message_africastalking\local\delivery::class)]
final class message_output_africastalking_test extends \advanced_testcase {
    use test_helper;

    /**
     * Outbox rows for a user.
     *
     * @param int $userid
     * @return \stdClass[]
     */
    private function rows(int $userid): array {
        global $DB;
        return array_values($DB->get_records(repository::TABLE, ['userid' => $userid], 'id ASC'));
    }

    /**
     * SMS and WhatsApp both go out when the user opted into both.
     */
    public function test_send_message_both_channels(): void {
        $this->resetAfterTest();
        $fake = $this->fake_transport();
        $this->mock_clock_with_frozen($this->nairobi('2026-12-30 10:00'));
        $user = $this->phone_user('+254712345678', true, true);

        $processor = new \message_output_africastalking();
        $this->assertTrue($processor->send_message($this->eventdata($user, 'Your “Market entry” essay was graded: 72/100')));

        $rows = $this->rows($user->id);
        $this->assertCount(2, $rows);
        [$sms, $wa] = $rows;
        $this->assertSame('sms', $sms->channel);
        $this->assertSame('africastalking_sms', $sms->provider);
        $this->assertSame(status::SENT, $sms->status);
        $this->assertSame('FAKE-1', $sms->providermsgid);
        $this->assertSame('KES 0.8000', $sms->providercost);
        $this->assertSame('gsm7', $sms->encoding, 'Curly quotes replaced so SMS stays GSM-7');
        $this->assertStringStartsWith('phpunit: Your "Market entry" essay', $sms->body);
        $this->assertStringNotContainsString('https://', $sms->body, 'No link in SMS by default');
        $this->assertEquals(1, $sms->segments);
        $this->assertEquals(0.0065, (float) $sms->costestimate);
        $this->assertEquals(0, $sms->simulated);

        $this->assertSame('whatsapp', $wa->channel);
        $this->assertSame('meta_whatsapp', $wa->provider);
        $this->assertStringContainsString('“Market entry”', $wa->body, 'WhatsApp keeps Unicode');
        $this->assertStringEndsWith('https://moodle.example/mod/assign/view.php?id=7', $wa->body);
        $this->assertEquals(0.01, (float) $wa->costestimate);
        $this->assertCount(2, $fake->sent);
        $this->assertSame('+254712345678', $fake->sent[0]['message']->recipient);
    }

    /**
     * Long text is truncated to the configured number of parts.
     */
    public function test_truncation_and_segments(): void {
        $this->resetAfterTest();
        $this->fake_transport();
        set_config('smsmaxsegments', 2, 'message_africastalking');
        $user = $this->phone_user('+2348031234567');
        $long = str_repeat('Reminder about the deadline. ', 30);
        (new \message_output_africastalking())->send_message($this->eventdata($user, $long));
        [$row] = $this->rows($user->id);
        $this->assertEquals(1, $row->truncated);
        $this->assertEquals(2, $row->segments);
        $this->assertLessThanOrEqual(306, (int) $row->charcount);
        $this->assertStringEndsWith('...', $row->body);
        $this->assertEquals(round(2 * 0.0230, 4), (float) $row->costestimate, 'Nigeria rate x 2 parts');
    }

    /**
     * Nothing is recorded when the user did not opt in, has no number, the type or channel is not allowed,
     * or the capability is prohibited.
     */
    public function test_skipped_cases(): void {
        global $DB;
        $this->resetAfterTest();
        $fake = $this->fake_transport();
        $processor = new \message_output_africastalking();

        $optedout = $this->phone_user('+254712345678', false, false);
        $processor->send_message($this->eventdata($optedout));

        $nophone = $this->phone_user('', true, false);
        $processor->send_message($this->eventdata($nophone));

        $user = $this->phone_user();
        $processor->send_message($this->eventdata($user, 'Badge', 'moodle', 'badgerecipientnotice'));

        set_config('channel_sms', 0, 'message_africastalking');
        $processor->send_message($this->eventdata($user));
        set_config('channel_sms', 1, 'message_africastalking');

        $role = $DB->get_field('role', 'id', ['shortname' => 'user']);
        assign_capability('message/africastalking:receive', CAP_PROHIBIT, $role, \context_system::instance()->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $processor->send_message($this->eventdata($user));

        $this->assertSame(0, $DB->count_records(repository::TABLE));
        $this->assertCount(0, $fake->sent);
        $this->assertFalse($processor->is_user_configured($optedout));
        $this->assertFalse($processor->is_user_configured($nophone));
    }

    /**
     * Profile mobile number is used as a fallback and normalised.
     */
    public function test_profile_phone_fallback(): void {
        $this->resetAfterTest();
        $this->fake_transport();
        $user = $this->phone_user('', true);
        $user->phone2 = '0722 000 111';
        user_update_user($user, false, false);
        $user = \core_user::get_user($user->id);

        $processor = new \message_output_africastalking();
        $this->assertTrue($processor->is_user_configured($user));
        $processor->send_message($this->eventdata($user));
        $this->assertSame('+254722000111', $this->rows($user->id)[0]->recipient);

        set_config('useprofilephone', 0, 'message_africastalking');
        $this->assertFalse($processor->is_user_configured($user));
    }

    /**
     * During quiet hours the message is deferred, not sent.
     */
    public function test_quiet_hours_defer(): void {
        $this->resetAfterTest();
        $fake = $this->fake_transport();
        $this->mock_clock_with_frozen($this->nairobi('2026-12-30 22:30'));
        $user = $this->phone_user();
        set_user_preference(recipient_preferences::PREF_QUIETSTART, '21:00', $user);
        set_user_preference(recipient_preferences::PREF_QUIETEND, '06:30', $user);

        (new \message_output_africastalking())->send_message($this->eventdata($user));
        [$row] = $this->rows($user->id);
        $this->assertSame(status::DEFERRED, $row->status);
        $this->assertEquals($this->nairobi('2026-12-31 06:30'), $row->nextattempt);
        $this->assertCount(0, $fake->sent);
    }

    /**
     * A rejected send is failed straight away; a transient one goes to retry with backoff.
     */
    public function test_rejected_and_transient(): void {
        $this->resetAfterTest();
        $fake = $this->fake_transport();
        $now = $this->nairobi('2026-12-30 10:00');
        $this->mock_clock_with_frozen($now);
        $user = $this->phone_user();
        $fake->script = [send_result::rejected('403 InvalidPhoneNumber'), send_result::transient('HTTP 0: timeout')];

        $processor = new \message_output_africastalking();
        $processor->send_message($this->eventdata($user));
        $processor->send_message($this->eventdata($user));
        [$rejected, $transient] = $this->rows($user->id);
        $this->assertSame(status::FAILED, $rejected->status);
        $this->assertSame('403 InvalidPhoneNumber', $rejected->lasterror);
        $this->assertSame(status::RETRY, $transient->status);
        $this->assertEquals(1, $transient->attempts);
        $this->assertEquals($now + 60, $transient->nextattempt);
    }

    /**
     * Through the real messaging stack: message_send() reaches the processor.
     */
    public function test_message_send_end_to_end(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $fake = $this->fake_transport();
        $sink = $this->redirectEmails();
        $user = $this->phone_user('+256772123456', true, true);

        $message = new \core\message\message();
        $message->component = 'moodle';
        $message->name = 'instantmessage';
        $message->userfrom = $this->getDataGenerator()->create_user(['firstname' => 'Grace', 'lastname' => 'Wanjiru']);
        $message->userto = $user;
        $message->subject = 'Office hours';
        $message->fullmessage = 'Office hours moved to Thursday 2pm.';
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = 'Office hours moved to Thursday 2pm.';
        $message->notification = 0;
        $message->courseid = SITEID;
        message_send($message);
        $sink->close();

        $rows = $this->rows($user->id);
        $this->assertCount(2, $rows);
        $this->assertSame('+256772123456', $rows[0]->recipient);
        $this->assertSame('moodle', $rows[0]->component);
        $this->assertSame('instantmessage', $rows[0]->eventtype);
        $this->assertStringContainsString('Office hours moved to Thursday 2pm.', $rows[0]->body);
        $this->assertCount(2, $fake->sent);
    }

    /**
     * Preferences form: validation, normalisation, quiet hours.
     */
    public function test_process_form(): void {
        $this->resetAfterTest();
        $processor = new \message_output_africastalking();

        $prefs = [];
        $processor->process_form((object) [
            'africastalking_form' => 1, 'africastalking_phone' => '0712 345 678', 'africastalking_sms' => '1',
            'africastalking_quieton' => '1', 'africastalking_quietstart' => '22:00', 'africastalking_quietend' => '06:00',
        ], $prefs);
        $this->assertSame('+254712345678', $prefs[recipient_preferences::PREF_PHONE]);
        $this->assertSame(1, $prefs[recipient_preferences::PREF_SMS]);
        $this->assertSame(0, $prefs[recipient_preferences::PREF_WHATSAPP], 'Unticked checkbox = opted out');
        $this->assertSame('22:00', $prefs[recipient_preferences::PREF_QUIETSTART]);

        $prefs = [];
        $processor->process_form((object) ['africastalking_form' => 1, 'africastalking_phone' => ''], $prefs);
        $this->assertSame('off', $prefs[recipient_preferences::PREF_QUIETSTART]);

        $this->expectException(\moodle_exception::class);
        $processor->process_form((object) ['africastalking_form' => 1, 'africastalking_phone' => '12345'], $prefs);
    }

    /**
     * System configuration: simulator needs no credentials, live mode does.
     */
    public function test_is_system_configured(): void {
        $this->resetAfterTest();
        $processor = new \message_output_africastalking();
        $this->assertTrue($processor->is_system_configured());
        set_config('mode', 'live', 'message_africastalking');
        set_config('at_apikey', '', 'message_africastalking');
        $this->assertFalse($processor->is_system_configured());
        set_config('at_apikey', 'not-a-real-key', 'message_africastalking');
        $this->assertTrue($processor->is_system_configured());
        set_config('channel_sms', 0, 'message_africastalking');
        set_config('channel_whatsapp', 0, 'message_africastalking');
        $this->assertFalse($processor->is_system_configured());
    }
}
