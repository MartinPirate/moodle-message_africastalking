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

namespace message_africastalking\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use message_africastalking\local\outbox\repository;
use message_africastalking\local\recipient_preferences;
use message_africastalking\tests\test_helper;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/message/output/africastalking/message_output_africastalking.php');
require_once($CFG->dirroot . '/message/output/africastalking/tests/fixtures/test_helper.php');

/**
 * Privacy provider tests.
 *
 * @package    message_africastalking
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \message_africastalking\privacy\provider
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
final class provider_test extends \core_privacy\tests\provider_testcase {
    use test_helper;

    /**
     * Two users with one SMS each.
     *
     * @return \stdClass[]
     */
    private function setup_users(): array {
        $this->fake_transport();
        $a = $this->phone_user('+254712345601', true);
        $b = $this->phone_user('+254712345602', true);
        $processor = new \message_output_africastalking();
        $processor->send_message($this->eventdata($a, 'Grade released for A'));
        $processor->send_message($this->eventdata($b, 'Grade released for B'));
        return [$a, $b];
    }

    /**
     * Metadata lists the table, the external providers and the preferences.
     */
    public function test_metadata(): void {
        $items = provider::get_metadata(new collection('message_africastalking'))->get_collection();
        $names = array_map(fn($i) => $i->get_name(), $items);
        $this->assertContains(repository::TABLE, $names);
        $this->assertContains('africastalking', $names);
        $this->assertContains('metawhatsapp', $names);
        $this->assertContains(recipient_preferences::PREF_PHONE, $names);
    }

    /**
     * Contexts, users, export of data and preferences.
     */
    public function test_contexts_and_export(): void {
        $this->resetAfterTest();
        [$a, $b] = $this->setup_users();
        $context = \context_user::instance($a->id);

        $contextlist = provider::get_contexts_for_userid($a->id);
        $this->assertEquals([$context->id], $contextlist->get_contextids());

        $userlist = new userlist($context, 'message_africastalking');
        provider::get_users_in_context($userlist);
        $this->assertEquals([$a->id], $userlist->get_userids());

        provider::export_user_data(new approved_contextlist($a, 'message_africastalking', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'message_africastalking'),
            get_string('outbox', 'message_africastalking')]);
        $this->assertCount(1, $data->messages);
        $this->assertSame('+254712345601', $data->messages[0]->recipient);
        $this->assertStringContainsString('Grade released for A', $data->messages[0]->body);

        provider::export_user_preferences($a->id);
        $prefs = writer::with_context(\context_system::instance())->get_user_preferences('message_africastalking');
        $this->assertSame('+254712345601', $prefs->{recipient_preferences::PREF_PHONE}->value);
        $this->assertSame('1', (string) $prefs->{recipient_preferences::PREF_SMS}->value);
    }

    /**
     * Deletion for one user, for a userlist and for a whole context leaves other users alone.
     */
    public function test_delete(): void {
        global $DB;
        $this->resetAfterTest();
        [$a, $b] = $this->setup_users();
        $c = $this->phone_user('+254712345603', true);
        (new \message_output_africastalking())->send_message($this->eventdata($c));

        provider::delete_data_for_user(new approved_contextlist(
            $a,
            'message_africastalking',
            [\context_user::instance($a->id)->id]
        ));
        $this->assertSame(0, $DB->count_records(repository::TABLE, ['userid' => $a->id]));
        $this->assertSame(1, $DB->count_records(repository::TABLE, ['userid' => $b->id]));

        $contextb = \context_user::instance($b->id);
        provider::delete_data_for_users(new approved_userlist($contextb, 'message_africastalking', [$b->id]));
        $this->assertSame(0, $DB->count_records(repository::TABLE, ['userid' => $b->id]));

        // A context that is not the user's own is ignored.
        provider::delete_data_for_users(new approved_userlist($contextb, 'message_africastalking', [$c->id]));
        $this->assertSame(1, $DB->count_records(repository::TABLE, ['userid' => $c->id]));

        provider::delete_data_for_all_users_in_context(\context_user::instance($c->id));
        $this->assertSame(0, $DB->count_records(repository::TABLE));
    }
}
