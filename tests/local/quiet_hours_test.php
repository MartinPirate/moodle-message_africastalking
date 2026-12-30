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

use message_africastalking\local\policy\quiet_hours;

#[\PHPUnit\Framework\Attributes\CoversClass(quiet_hours::class)]
/**
 * Quiet hours tests.
 *
 * @package    message_africastalking
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \message_africastalking\local\policy\quiet_hours
 */
final class quiet_hours_test extends \basic_testcase {
    /**
     * Timestamp for a local time in Nairobi (UTC+3, no DST).
     *
     * @param string $local
     * @return int
     */
    private function nairobi(string $local): int {
        return (new \DateTimeImmutable($local, new \DateTimeZone('Africa/Nairobi')))->getTimestamp();
    }

    /**
     * A window that wraps midnight.
     */
    public function test_overnight_window(): void {
        $q = new quiet_hours('21:00', '06:30', new \DateTimeZone('Africa/Nairobi'));
        $this->assertTrue($q->is_enabled());
        $this->assertFalse($q->is_quiet($this->nairobi('2026-12-30 20:59')));
        $this->assertTrue($q->is_quiet($this->nairobi('2026-12-30 21:00')));
        $this->assertTrue($q->is_quiet($this->nairobi('2026-12-31 02:00')));
        $this->assertTrue($q->is_quiet($this->nairobi('2026-12-31 06:29')));
        $this->assertFalse($q->is_quiet($this->nairobi('2026-12-31 06:30')));

        // Evening: held until 06:30 the next morning. After midnight: until 06:30 the same day.
        $this->assertSame($this->nairobi('2026-12-31 06:30'), $q->next_allowed($this->nairobi('2026-12-30 22:15')));
        $this->assertSame($this->nairobi('2026-12-31 06:30'), $q->next_allowed($this->nairobi('2026-12-31 03:00')));
        // Outside the window: now.
        $noon = $this->nairobi('2026-12-31 12:00');
        $this->assertSame($noon, $q->next_allowed($noon));
    }

    /**
     * A same-day window.
     */
    public function test_daytime_window(): void {
        $q = new quiet_hours('13:00', '14:00', new \DateTimeZone('Africa/Nairobi'));
        $this->assertTrue($q->is_quiet($this->nairobi('2026-12-30 13:30')));
        $this->assertFalse($q->is_quiet($this->nairobi('2026-12-30 14:00')));
        $this->assertFalse($q->is_quiet($this->nairobi('2026-12-30 12:59')));
        $this->assertSame($this->nairobi('2026-12-30 14:00'), $q->next_allowed($this->nairobi('2026-12-30 13:10')));
    }

    /**
     * The window is evaluated in the recipient's timezone.
     */
    public function test_timezone(): void {
        // 21:30 in Nairobi (UTC+3) is 19:30 in Lagos (UTC+1): quiet in one, not in the other.
        $moment = $this->nairobi('2026-12-30 21:30');
        $this->assertTrue((new quiet_hours('21:00', '06:30', new \DateTimeZone('Africa/Nairobi')))->is_quiet($moment));
        $this->assertFalse((new quiet_hours('21:00', '06:30', new \DateTimeZone('Africa/Lagos')))->is_quiet($moment));
    }

    /**
     * Disabled or invalid windows never block.
     */
    public function test_disabled(): void {
        $tz = new \DateTimeZone('UTC');
        $this->assertFalse((new quiet_hours('', '', $tz))->is_enabled());
        $this->assertFalse((new quiet_hours('25:00', '06:00', $tz))->is_enabled());
        $this->assertFalse((new quiet_hours('08:00', '08:00', $tz))->is_quiet(time()));
        $this->assertNull(quiet_hours::parse_time('7pm'));
        $this->assertSame(21 * 60 + 5, quiet_hours::parse_time('21:05'));
    }

    /**
     * DST: the window end is a wall-clock time, also on the night clocks change.
     */
    public function test_dst_night(): void {
        $tz = new \DateTimeZone('Europe/London'); // Clocks go forward 01:00 -> 02:00 on 29 Mar 2026.
        $q = new quiet_hours('22:00', '07:00', $tz);
        $start = (new \DateTimeImmutable('2026-03-28 23:00', $tz))->getTimestamp();
        $expected = (new \DateTimeImmutable('2026-03-29 07:00', $tz))->getTimestamp();
        $this->assertSame($expected, $q->next_allowed($start));
        $this->assertSame(7 * HOURSECS, $expected - $start, 'One hour lost to DST');
    }
}
