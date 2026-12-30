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

namespace message_africastalking\tests;

use message_africastalking\local\recipient_preferences;
use message_africastalking\local\transport\transport;

/**
 * Shared helpers for message_africastalking tests.
 *
 * @package    message_africastalking
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait test_helper {
    /**
     * Swap the transport in DI for a fake one.
     *
     * @return fake_transport
     */
    protected function fake_transport(): fake_transport {
        global $CFG;
        require_once($CFG->dirroot . '/message/output/africastalking/tests/fixtures/fake_transport.php');
        $fake = new fake_transport();
        \core\di::set(transport::class, $fake);
        return $fake;
    }

    /**
     * A student with a phone and opt-ins.
     *
     * @param string $phone
     * @param bool $sms
     * @param bool $whatsapp
     * @param string $timezone
     * @return \stdClass
     */
    protected function phone_user(
        string $phone = '+254712345678',
        bool $sms = true,
        bool $whatsapp = false,
        string $timezone = 'Africa/Nairobi'
    ): \stdClass {
        $user = $this->getDataGenerator()->create_user(['timezone' => $timezone]);
        set_user_preference(recipient_preferences::PREF_PHONE, $phone, $user);
        set_user_preference(recipient_preferences::PREF_SMS, (int) $sms, $user);
        set_user_preference(recipient_preferences::PREF_WHATSAPP, (int) $whatsapp, $user);
        // Tests choose their own time; quiet hours off unless a test turns them on.
        set_user_preference(recipient_preferences::PREF_QUIETSTART, 'off', $user);
        set_user_preference(recipient_preferences::PREF_QUIETEND, 'off', $user);
        return \core_user::get_user($user->id);
    }

    /**
     * Minimal message data as core passes it to processors.
     *
     * @param \stdClass $userto
     * @param string $small
     * @param string $component
     * @param string $name
     * @return \stdClass
     */
    protected function eventdata(
        \stdClass $userto,
        string $small = 'Your essay was graded: 72/100',
        string $component = 'mod_assign',
        string $name = 'assign_notification'
    ): \stdClass {
        return (object) [
            'userto' => $userto,
            'userfrom' => \core_user::get_noreply_user(),
            'component' => $component,
            'name' => $name,
            'subject' => 'Feedback available',
            'smallmessage' => $small,
            'fullmessage' => $small,
            'fullmessagehtml' => '<p>' . $small . '</p>',
            'contexturl' => 'https://moodle.example/mod/assign/view.php?id=7',
            'notification' => 1,
        ];
    }

    /**
     * Timestamp for a Nairobi wall-clock time.
     *
     * @param string $local
     * @return int
     */
    protected function nairobi(string $local): int {
        return (new \DateTimeImmutable($local, new \DateTimeZone('Africa/Nairobi')))->getTimestamp();
    }
}
