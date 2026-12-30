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

use message_africastalking\local\text\segmenter;

/**
 * GSM-7 / UCS-2 detection and segment counting tests.
 *
 * @package    message_africastalking
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \message_africastalking\local\text\segmenter
 */
#[\PHPUnit\Framework\Attributes\CoversClass(segmenter::class)]
final class segmenter_test extends \basic_testcase {
    /**
     * Encoding detection.
     */
    public function test_detect_encoding(): void {
        $s = new segmenter();
        $this->assertSame(segmenter::GSM7, $s->detect_encoding('Assignment due Fri 17:00! Grade: 78%'));
        $this->assertSame(segmenter::GSM7, $s->detect_encoding('Ça fait 5€ @ Café [ok] {x} ~ ^ | \\'));
        $this->assertSame(segmenter::UCS2, $s->detect_encoding('Habari 👋'));
        $this->assertSame(segmenter::UCS2, $s->detect_encoding('“Smart quotes”'));
        $this->assertSame(segmenter::UCS2, $s->detect_encoding('Ê'), 'Ê is not in GSM-7 (only É is)');
        $this->assertSame(segmenter::GSM7, $s->detect_encoding(''));
    }

    /**
     * Segment counting at the boundaries.
     *
     * @return array
     */
    public static function boundaries_provider(): array {
        return [
            'gsm 160 = 1' => [str_repeat('a', 160), segmenter::GSM7, 160, 1],
            'gsm 161 = 2' => [str_repeat('a', 161), segmenter::GSM7, 161, 2],
            'gsm 306 = 2' => [str_repeat('a', 306), segmenter::GSM7, 306, 2],
            'gsm 307 = 3' => [str_repeat('a', 307), segmenter::GSM7, 307, 3],
            'gsm 80 euro = 160 septets = 1' => [str_repeat('€', 80), segmenter::GSM7, 160, 1],
            'gsm 81 euro = 162 septets = 2' => [str_repeat('€', 81), segmenter::GSM7, 162, 2],
            // 152 'a' + '{' (2 septets) does not fit part 1 (153), so it moves: part 2 holds '{' + rest.
            'escape never split' => [str_repeat('a', 152) . '{' . str_repeat('a', 152), segmenter::GSM7, 306, 3],
            'ucs2 70 = 1' => [str_repeat('é', 69) . 'ж', segmenter::UCS2, 70, 1],
            'ucs2 71 = 2' => [str_repeat('ж', 71), segmenter::UCS2, 71, 2],
            'ucs2 134 = 2' => [str_repeat('ж', 134), segmenter::UCS2, 134, 2],
            'ucs2 135 = 3' => [str_repeat('ж', 135), segmenter::UCS2, 135, 3],
            'emoji = 2 units' => [str_repeat('😀', 35), segmenter::UCS2, 70, 1],
            // 66 units + emoji (2): the pair cannot be split across part 1 (67).
            'surrogate never split' => [str_repeat('ж', 66) . '😀' . str_repeat('ж', 66), segmenter::UCS2, 134, 3],
        ];
    }

    /**
     * Units and parts.
     *
     * @param string $text
     * @param string $encoding
     * @param int $units
     * @param int $segments
     * @dataProvider boundaries_provider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('boundaries_provider')]
    public function test_analyse(string $text, string $encoding, int $units, int $segments): void {
        $info = (new segmenter())->analyse($text);
        $this->assertSame($encoding, $info->encoding);
        $this->assertSame($units, $info->units);
        $this->assertSame($segments, $info->segments);
    }

    /**
     * Capacity helper used by the settings page.
     */
    public function test_capacity(): void {
        $this->assertSame(160, segmenter::capacity(segmenter::GSM7, 1));
        $this->assertSame(306, segmenter::capacity(segmenter::GSM7, 2));
        $this->assertSame(70, segmenter::capacity(segmenter::UCS2, 1));
        $this->assertSame(201, segmenter::capacity(segmenter::UCS2, 3));
    }
}
