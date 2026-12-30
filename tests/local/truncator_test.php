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
use message_africastalking\local\text\truncator;

#[\PHPUnit\Framework\Attributes\CoversClass(truncator::class)]
/**
 * Smart truncation tests.
 *
 * @package    message_africastalking
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \message_africastalking\local\text\truncator
 */
final class truncator_test extends \basic_testcase {
    /**
     * Text that fits is untouched.
     */
    public function test_fits_unchanged(): void {
        $t = new truncator();
        $this->assertSame(['Short message', false], $t->fit_sms('Short message', 1));
        $this->assertSame([str_repeat('a', 306), false], $t->fit_sms(str_repeat('a', 306), 2));
    }

    /**
     * GSM-7 text is cut at a word boundary, ends with "..." and fits the budget exactly.
     */
    public function test_gsm_word_boundary(): void {
        $t = new truncator();
        $text = trim(str_repeat('deadline ', 40)); // 359 chars.
        [$out, $truncated] = $t->fit_sms($text, 1);
        $this->assertTrue($truncated);
        $this->assertStringEndsWith('deadline...', $out);
        $info = (new segmenter())->analyse($out);
        $this->assertSame(segmenter::GSM7, $info->encoding, 'Ellipsis must not switch to UCS-2');
        $this->assertSame(1, $info->segments);
        $this->assertLessThanOrEqual(160, $info->units);
        $this->assertGreaterThan(140, $info->units, 'Should use most of the budget');
    }

    /**
     * Multi-part budget.
     */
    public function test_gsm_two_parts(): void {
        [$out, $truncated] = (new truncator())->fit_sms(str_repeat('word ', 100), 2);
        $this->assertTrue($truncated);
        $this->assertSame(2, (new segmenter())->analyse($out)->segments);
    }

    /**
     * UCS-2 text uses the Unicode ellipsis and never splits an emoji.
     */
    public function test_ucs2_emoji(): void {
        $text = str_repeat('😀', 50); // 100 units.
        [$out, $truncated] = (new truncator())->fit_sms($text, 1);
        $this->assertTrue($truncated);
        $this->assertStringEndsWith('…', $out);
        $this->assertTrue(mb_check_encoding($out, 'UTF-8'));
        $info = (new segmenter())->analyse($out);
        $this->assertSame(1, $info->segments);
        $this->assertSame(69, $info->units, '34 emoji (68 units) + ellipsis (1)');
    }

    /**
     * Without spaces near the end the text is cut hard.
     */
    public function test_no_word_boundary(): void {
        [$out] = (new truncator())->fit_sms('a ' . str_repeat('x', 300), 1);
        $this->assertSame(160, \core_text::strlen($out));
        $this->assertStringEndsWith('x...', $out);
    }

    /**
     * WhatsApp character budget.
     */
    public function test_fit_chars(): void {
        $t = new truncator();
        $this->assertSame(['Hello', false], $t->fit_chars('Hello', 100));
        [$out, $truncated] = $t->fit_chars(str_repeat('Habari yako ', 20), 100);
        $this->assertTrue($truncated);
        $this->assertLessThanOrEqual(100, \core_text::strlen($out));
        $this->assertStringEndsWith('yako…', $out);
    }

    /**
     * Typographic punctuation is mapped to GSM-7.
     */
    public function test_gsm_friendly(): void {
        $t = new truncator();
        $out = $t->gsm_friendly('“Essay” – due Friday… it’s worth 20%');
        $this->assertSame('"Essay" - due Friday... it\'s worth 20%', $out);
        $this->assertSame(segmenter::GSM7, (new segmenter())->detect_encoding($out));
    }
}
