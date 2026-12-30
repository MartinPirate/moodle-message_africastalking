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
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use message_africastalking\local\outbox\repository;
use message_africastalking\local\recipient_preferences;

/**
 * Privacy provider: phone number preferences, the message log, and the external providers.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(repository::TABLE, [
            'userid' => 'privacy:metadata:outbox:userid',
            'channel' => 'privacy:metadata:outbox:channel',
            'recipient' => 'privacy:metadata:outbox:recipient',
            'body' => 'privacy:metadata:outbox:body',
            'status' => 'privacy:metadata:outbox:status',
            'costestimate' => 'privacy:metadata:outbox:costestimate',
            'timecreated' => 'privacy:metadata:outbox:timecreated',
        ], 'privacy:metadata:outbox');

        $collection->add_external_location_link('africastalking', [
            'phone' => 'privacy:metadata:external:phone',
            'message' => 'privacy:metadata:external:message',
        ], 'privacy:metadata:external:africastalking');
        $collection->add_external_location_link('metawhatsapp', [
            'phone' => 'privacy:metadata:external:phone',
            'message' => 'privacy:metadata:external:message',
        ], 'privacy:metadata:external:metawhatsapp');

        foreach (recipient_preferences::ALL as $pref) {
            $collection->add_user_preference($pref, 'privacy:metadata:preference:' . str_replace(
                'message_processor_africastalking_',
                '',
                $pref
            ));
        }
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {" . repository::TABLE . "} o ON o.userid = ctx.instanceid AND ctx.contextlevel = :userlevel
                 WHERE o.userid = :userid";
        $contextlist->add_from_sql($sql, ['userlevel' => CONTEXT_USER, 'userid' => $userid]);
        return $contextlist;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_user) {
            return;
        }
        $userlist->add_from_sql(
            'userid',
            'SELECT userid FROM {' . repository::TABLE . '} WHERE userid = :userid',
            ['userid' => $context->instanceid]
        );
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_user || (int) $context->instanceid !== $userid) {
                continue;
            }
            $rows = $DB->get_records(repository::TABLE, ['userid' => $userid], 'timecreated ASC');
            $messages = array_map(fn($r) => (object) [
                'channel' => $r->channel,
                'provider' => $r->provider,
                'recipient' => $r->recipient,
                'notification' => $r->component . '/' . $r->eventtype,
                'body' => $r->body,
                'segments' => (int) $r->segments,
                'status' => $r->status,
                'costestimate' => format_float($r->costestimate, 4) . ' ' . $r->currency,
                'timecreated' => transform::datetime($r->timecreated),
                'timedelivered' => $r->timedelivered ? transform::datetime($r->timedelivered) : '-',
            ], array_values($rows));
            if ($messages) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'message_africastalking'), get_string('outbox', 'message_africastalking')],
                    (object) ['messages' => $messages]
                );
            }
        }
    }

    #[\Override]
    public static function export_user_preferences(int $userid) {
        foreach (recipient_preferences::ALL as $pref) {
            $value = get_user_preferences($pref, null, $userid);
            if ($value !== null && $value !== '') {
                $short = str_replace('message_processor_africastalking_', '', $pref);
                writer::export_user_preference(
                    'message_africastalking',
                    $pref,
                    $value,
                    get_string('privacy:metadata:preference:' . $short, 'message_africastalking')
                );
            }
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context instanceof \context_user) {
            $DB->delete_records(repository::TABLE, ['userid' => $context->instanceid]);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_user && (int) $context->instanceid === $userid) {
                $DB->delete_records(repository::TABLE, ['userid' => $userid]);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $context = $userlist->get_context();
        if (!$context instanceof \context_user) {
            return;
        }
        if (in_array((int) $context->instanceid, array_map('intval', $userlist->get_userids()), true)) {
            $DB->delete_records(repository::TABLE, ['userid' => $context->instanceid]);
        }
    }
}
