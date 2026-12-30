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

namespace message_africastalking\task;

use message_africastalking\local\delivery;
use message_africastalking\local\outbox\repository;
use message_africastalking\local\outbox\status;
use message_africastalking\local\provider\send_result;
use message_africastalking\local\recipient_preferences;
use message_africastalking\local\services;
use message_africastalking\local\transport\simulator_transport;
use message_africastalking\local\transport\transport;
use message_africastalking\tests\test_helper;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/message/output/africastalking/message_output_africastalking.php');
require_once($CFG->dirroot . '/message/output/africastalking/tests/fixtures/test_helper.php');

/**
 * Retry queue task tests.
 *
 * @package    message_africastalking
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \message_africastalking\task\process_queue
 * @covers \message_africastalking\local\delivery
 */
#[\PHPUnit\Framework\Attributes\CoversClass(process_queue::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\message_africastalking\local\delivery::class)]
final class process_queue_test extends \advanced_testcase {
    use test_helper;

    /**
     * Run the task quietly.
     */
    private function run_task(): void {
        ob_start();
        (new process_queue())->execute();
        ob_end_clean();
    }

    /**
     * Exponential backoff with a ceiling.
     */
    public function test_backoff(): void {
        $this->assertSame(60, delivery::backoff(1, 60));
        $this->assertSame(120, delivery::backoff(2, 60));
        $this->assertSame(240, delivery::backoff(3, 60));
        $this->assertSame(960, delivery::backoff(5, 60));
        $this->assertSame(delivery::MAX_BACKOFF, delivery::backoff(30, 60));
    }

    /**
     * A transient failure is retried with growing delays and then marked failed after max attempts.
     */
    public function test_retries_with_backoff_then_fail(): void {
        $this->resetAfterTest();
        $fake = $this->fake_transport();
        set_config('maxattempts', 3, 'message_africastalking');
        $start = $this->nairobi('2026-12-30 10:00');
        $clock = $this->mock_clock_with_frozen($start);
        $user = $this->phone_user();
        $fake->script = array_fill(0, 3, send_result::transient('HTTP 503'));

        (new \message_output_africastalking())->send_message($this->eventdata($user));
        $id = (int) array_key_first($GLOBALS['DB']->get_records(repository::TABLE, ['userid' => $user->id]));
        $row = services::repository()->get($id);
        $this->assertSame(status::RETRY, $row->status);
        $this->assertEquals($start + 60, $row->nextattempt);

        // Not due yet: nothing happens.
        $clock->set_to($start + 30);
        $this->run_task();
        $this->assertCount(1, $fake->sent);

        // Due: second attempt, next delay doubles.
        $clock->set_to($start + 60);
        $this->run_task();
        $row = services::repository()->get($id);
        $this->assertCount(2, $fake->sent);
        $this->assertSame(status::RETRY, $row->status);
        $this->assertEquals(2, $row->attempts);
        $this->assertEquals($start + 60 + 120, $row->nextattempt);

        // Third attempt fails too: max reached.
        $clock->set_to($start + 180);
        $this->run_task();
        $row = services::repository()->get($id);
        $this->assertSame(status::FAILED, $row->status);
        $this->assertEquals(3, $row->attempts);
        $this->assertStringContainsString('HTTP 503', $row->lasterror);
    }

    /**
     * A retry that comes due during quiet hours is deferred again, not sent.
     */
    public function test_retry_respects_quiet_hours(): void {
        $this->resetAfterTest();
        $fake = $this->fake_transport();
        $clock = $this->mock_clock_with_frozen($this->nairobi('2026-12-30 20:59'));
        $user = $this->phone_user();
        set_user_preference(recipient_preferences::PREF_QUIETSTART, '21:00', $user);
        set_user_preference(recipient_preferences::PREF_QUIETEND, '06:30', $user);
        $fake->script = [send_result::transient('timeout')];

        (new \message_output_africastalking())->send_message($this->eventdata($user));
        $clock->set_to($this->nairobi('2026-12-30 21:05'));
        $this->run_task();
        $row = array_values($GLOBALS['DB']->get_records(repository::TABLE, ['userid' => $user->id]))[0];
        $this->assertSame(status::DEFERRED, $row->status);
        $this->assertEquals($this->nairobi('2026-12-31 06:30'), $row->nextattempt);
        $this->assertCount(1, $fake->sent);

        // Morning: delivered.
        $clock->set_to($this->nairobi('2026-12-31 06:30'));
        $this->run_task();
        $this->assertSame(status::SENT, services::repository()->get((int) $row->id)->status);
        $this->assertCount(2, $fake->sent);
    }

    /**
     * Queued rows (send immediately off) are sent by the task; stale "sending" rows are recovered.
     */
    public function test_queued_and_stale_sending(): void {
        $this->resetAfterTest();
        $fake = $this->fake_transport();
        set_config('deliverimmediately', 0, 'message_africastalking');
        $now = $this->nairobi('2026-12-30 12:00');
        $clock = $this->mock_clock_with_frozen($now);
        $user = $this->phone_user();
        (new \message_output_africastalking())->send_message($this->eventdata($user));
        $this->assertCount(0, $fake->sent);

        // A row abandoned mid-send by a crashed process.
        $stale = services::repository()->insert((object) [
            'userid' => $user->id, 'channel' => 'sms', 'provider' => 'africastalking_sms', 'simulated' => 0,
            'recipient' => '+254712345678', 'component' => 'mod_forum', 'eventtype' => 'posts', 'body' => 'Stale',
            'encoding' => 'gsm7', 'charcount' => 5, 'segments' => 1, 'truncated' => 0, 'costestimate' => 0.0065,
            'currency' => 'USD', 'status' => status::SENDING, 'attempts' => 0, 'nextattempt' => $now - HOURSECS,
            'timecreated' => $now - HOURSECS, 'timemodified' => $now - HOURSECS,
        ]);
        $this->run_task();
        $this->assertCount(2, $fake->sent);
        $this->assertSame(status::SENT, services::repository()->get($stale)->status);
        $this->assertSame(0, $GLOBALS['DB']->count_records(repository::TABLE, ['status' => status::QUEUED]));
    }

    /**
     * Simulator mode: the task also plays the provider's delivery reports (delivered / failed by number).
     */
    public function test_simulator_end_to_end(): void {
        global $DB;
        $this->resetAfterTest();
        \core\di::set(transport::class, new simulator_transport());
        $this->mock_clock_with_frozen($this->nairobi('2026-12-30 12:00'));
        $ok = $this->phone_user('+254712345678', true, true);
        $absent = $this->phone_user('+254712345679', true);
        $invalid = $this->phone_user('+254712345000', true);
        $flaky = $this->phone_user('+254712345688', true);

        $processor = new \message_output_africastalking();
        foreach ([$ok, $absent, $invalid, $flaky] as $user) {
            $processor->send_message($this->eventdata($user));
        }
        $this->run_task();

        $status = fn($u, $channel = 'sms') => $DB->get_field(
            repository::TABLE,
            'status',
            ['userid' => $u->id, 'channel' => $channel]
        );
        $this->assertSame(status::DELIVERED, $status($ok));
        $this->assertSame(status::DELIVERED, $status($ok, 'whatsapp'));
        $this->assertSame(status::FAILED, $status($absent));
        $this->assertSame('AbsentSubscriber', $DB->get_field(repository::TABLE, 'lasterror', ['userid' => $absent->id]));
        $this->assertSame(status::FAILED, $status($invalid));
        $this->assertStringContainsString(
            'InvalidPhoneNumber',
            $DB->get_field(repository::TABLE, 'lasterror', ['userid' => $invalid->id])
        );
        $this->assertSame(status::RETRY, $status($flaky));
        $this->assertEquals(4, $DB->count_records(repository::TABLE, ['simulated' => 1, 'channel' => 'sms']));
    }
}
