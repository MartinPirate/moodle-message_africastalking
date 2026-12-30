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

use message_africastalking\local\outbox\status;
use message_africastalking\local\policy\daily_cap;
use message_africastalking\tests\test_helper;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/message/output/africastalking/tests/fixtures/test_helper.php');

/**
 * Daily cap tests.
 *
 * @package    message_africastalking
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \message_africastalking\local\policy\daily_cap
 */
#[\PHPUnit\Framework\Attributes\CoversClass(daily_cap::class)]
final class daily_cap_test extends \advanced_testcase {
    use test_helper;

    /**
     * The cap counts sends since local midnight and caps the rest.
     */
    public function test_cap_reached_and_reset_at_local_midnight(): void {
        $this->resetAfterTest();
        $this->fake_transport();
        set_config('dailycap', 3, 'message_africastalking');
        $clock = $this->mock_clock_with_frozen($this->nairobi('2026-12-30 09:00'));
        $user = $this->phone_user();
        $prefs = recipient_preferences::load($user, new config());
        $dispatcher = services::dispatcher();

        $statuses = [];
        for ($i = 0; $i < 5; $i++) {
            [$id] = $dispatcher->dispatch($this->eventdata($user, "Message $i"), $prefs);
            $statuses[] = services::repository()->get($id)->status;
        }
        $this->assertSame([status::SENT, status::SENT, status::SENT, status::CAPPED, status::CAPPED], $statuses);
        $capped = services::repository()->get($id);
        $this->assertEquals(0, $capped->costestimate, 'Capped messages cost nothing');
        $this->assertStringContainsString('3', $capped->lasterror);

        $cap = new daily_cap(services::repository(), 3);
        $this->assertSame(3, $cap->used($user->id, $clock->time(), $prefs->timezone), 'Capped rows do not count');

        // 23:59 the same day: still capped. 00:01 next day in Nairobi: allowed again.
        $clock->set_to($this->nairobi('2026-12-30 23:59'));
        $this->assertTrue($cap->is_reached($user->id, $clock->time(), $prefs->timezone));
        $clock->set_to($this->nairobi('2026-12-31 00:01'));
        $this->assertFalse($cap->is_reached($user->id, $clock->time(), $prefs->timezone));
        [$id] = services::dispatcher()->dispatch($this->eventdata($user, 'New day'), $prefs);
        $this->assertSame(status::SENT, services::repository()->get($id)->status);
    }

    /**
     * Cap 0 = unlimited; the cap is per user.
     */
    public function test_unlimited_and_per_user(): void {
        $this->resetAfterTest();
        $this->fake_transport();
        $this->mock_clock_with_frozen($this->nairobi('2026-12-30 10:00'));
        $repo = services::repository();
        $a = $this->phone_user('+254712345601');
        $b = $this->phone_user('+254712345602');

        set_config('dailycap', 1, 'message_africastalking');
        $prefsa = recipient_preferences::load($a, new config());
        $prefsb = recipient_preferences::load($b, new config());
        [$id1] = services::dispatcher()->dispatch($this->eventdata($a), $prefsa);
        [$id2] = services::dispatcher()->dispatch($this->eventdata($b), $prefsb);
        [$id3] = services::dispatcher()->dispatch($this->eventdata($a), $prefsa);
        $this->assertSame(status::SENT, $repo->get($id1)->status);
        $this->assertSame(status::SENT, $repo->get($id2)->status, 'Another user has their own cap');
        $this->assertSame(status::CAPPED, $repo->get($id3)->status);

        set_config('dailycap', 0, 'message_africastalking');
        [$id4] = services::dispatcher()->dispatch($this->eventdata($a), $prefsa);
        $this->assertSame(status::SENT, $repo->get($id4)->status);
    }
}
