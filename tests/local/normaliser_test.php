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

use message_africastalking\local\phone\normaliser;

#[\PHPUnit\Framework\Attributes\CoversClass(normaliser::class)]
/**
 * E.164 normalisation tests.
 *
 * @package    message_africastalking
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \message_africastalking\local\phone\normaliser
 */
final class normaliser_test extends \basic_testcase {
    /**
     * Inputs and expected E.164 output.
     *
     * @return array
     */
    public static function numbers_provider(): array {
        return [
            // Kenya, every way people type it.
            'KE local' => ['0712345678', 'KE', '+254712345678'],
            'KE spaced' => ['0712 345 678', 'KE', '+254712345678'],
            'KE plus' => ['+254 712-345-678', 'KE', '+254712345678'],
            'KE 00' => ['00254712345678', 'KE', '+254712345678'],
            'KE no plus' => ['254712345678', 'KE', '+254712345678'],
            'KE no trunk zero' => ['712345678', 'KE', '+254712345678'],
            'KE trunk zero after code' => ['+254 0712 345678', 'KE', '+254712345678'],
            'KE 01x range' => ['0110 123456', 'KE', '+254110123456'],
            'KE brackets' => ['(0712) 345.678', 'KE', '+254712345678'],
            // Other markets, international form.
            'NG' => ['+234 803 123 4567', 'KE', '+2348031234567'],
            'NG local with NG default' => ['0803 123 4567', 'NG', '+2348031234567'],
            'UG' => ['+256 772 123456', 'KE', '+256772123456'],
            'UG local' => ['0772123456', 'UG', '+256772123456'],
            'TZ' => ['+255 754 123 456', 'KE', '+255754123456'],
            'TZ 06x' => ['0655123456', 'TZ', '+255655123456'],
            'RW' => ['+250 788 123 456', 'KE', '+250788123456'],
            'ZA' => ['+27 82 123 4567', 'KE', '+27821234567'],
            'ZA local' => ['082 123 4567', 'ZA', '+27821234567'],
            'GH' => ['+233 24 123 4567', 'KE', '+233241234567'],
            'GH local' => ['0541234567', 'GH', '+233541234567'],
            // Invalid.
            'KE landline' => ['020 1234567', 'KE', null],
            'too short' => ['07123', 'KE', null],
            'too long' => ['07123456789', 'KE', null],
            'unsupported country' => ['+44 7700 900123', 'KE', null],
            'letters' => ['0712abc678', 'KE', null],
            'empty' => ['', 'KE', null],
            'null' => [null, 'KE', null],
            'NG with wrong length' => ['+234 803 123 456', 'KE', null],
            'RW landline prefix' => ['+250 252 123 456', 'KE', null],
            'injection attempt' => ["0712345678\n<script>", 'KE', null],
        ];
    }

    /**
     * Normalisation.
     *
     * @param string|null $input
     * @param string $default
     * @param string|null $expected
     * @dataProvider numbers_provider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('numbers_provider')]
    public function test_normalise(?string $input, string $default, ?string $expected): void {
        $this->assertSame($expected, (new normaliser($default))->normalise($input));
    }

    /**
     * Country detection and default fallback.
     */
    public function test_country_and_default(): void {
        $n = new normaliser('UG');
        $this->assertSame('UG', $n->country_of('0772123456'));
        $this->assertSame('KE', $n->country_of('+254712345678'));
        $this->assertSame('ZA', $n->country_of('+27821234567'));
        $this->assertNull($n->country_of('nonsense'));
        // Unsupported default falls back to Kenya.
        $this->assertSame('+254712345678', (new normaliser('XX'))->normalise('0712345678'));
    }

    /**
     * Masking for lists.
     */
    public function test_mask(): void {
        $this->assertSame('+254••••••678', normaliser::mask('+254712345678'));
    }
}
