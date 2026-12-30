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

/**
 * Demo seed: phone numbers + opt-ins for BUS101 students, then real Moodle notifications.
 *
 * Fires genuine notifications through Moodle's messaging stack (no fake rows): a course
 * announcement in the Announcements forum, released assignment grades, an "assignment due soon"
 * reminder and a direct message from the tutor. The plugin (in simulator mode) records the SMS and
 * WhatsApp messages in the Outbox, then the queue task plays the providers' delivery reports.
 *
 * Re-running resets the demo: it removes the previous demo announcement, assignments and the
 * Outbox rows of the demo students, then seeds again. Never calls a real provider: it refuses to
 * run unless the plugin is in simulator mode.
 *
 * Run from the Moodle root: php message/output/africastalking/cli/seed_demo.php [--course=BUS101]
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

// Work when the plugin is symlinked into Moodle: resolve config.php from the script path as invoked.
$script = $_SERVER['SCRIPT_FILENAME'] ?? __FILE__;
if ($script !== '' && $script[0] !== '/') {
    $script = getcwd() . '/' . $script;
}
$configfile = null;
foreach ([dirname($script, 5) . '/config.php', dirname(__DIR__, 4) . '/config.php'] as $candidate) {
    if (is_readable($candidate)) {
        $configfile = $candidate;
        break;
    }
}
if ($configfile === null) {
    fwrite(STDERR, "Cannot find Moodle config.php; run this from the Moodle root.\n");
    exit(1);
}
require($configfile);
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/mod/forum/lib.php');

use message_africastalking\local\outbox\repository;
use message_africastalking\local\recipient_preferences;
use message_africastalking\local\services;

[$options] = cli_get_params(['course' => 'BUS101', 'help' => false], ['h' => 'help']);
if ($options['help']) {
    cli_writeln("Seed the SMS & WhatsApp notification demo.\n--course=SHORTNAME  Course to use (default BUS101)");
    exit(0);
}
if (!services::config()->is_simulator()) {
    cli_error('message_africastalking is in live mode. The demo seed only runs in simulator mode.');
}
if (!$DB->get_field('message_processors', 'enabled', ['name' => 'africastalking'])) {
    cli_error('Enable the "SMS & WhatsApp" message output first (Site administration > Messaging > Notification settings).');
}

// Keep the output short: the tasks run below print a lot through mtrace().
/**
 * Swallow mtrace() output from the tasks this script runs.
 *
 * @param string $line
 * @param string $eol
 */
function message_africastalking_seed_quiet(string $line, string $eol): void {
}
$CFG->mtrace_wrapper = 'message_africastalking_seed_quiet';
// Mail is disabled on demo sites; hide the core "not sending email" debugging noise.
$CFG->debugdisplay = 0;

$course = $DB->get_record('course', ['shortname' => $options['course']], '*', MUST_EXIST);
$teacher = $DB->get_record('user', ['username' => 'teacher1'], '*', MUST_EXIST);
\core\session\manager::set_user(get_admin());

// 1. Phone numbers, opt-ins, timezones. The simulator decides outcomes from the last digits:
// ...000 rejected, ...88 transient (retries), ...9 delivery report "failed", anything else delivered.
$students = [
    // Username => [phone pref, profile mobile, sms, whatsapp, timezone, quiet hours now?].
    'student1' => ['+254712345678', '', 1, 1, 'Africa/Nairobi', false],
    'student2' => ['0772 123 456', '', 1, 0, 'Africa/Kampala', false],
    'student3' => ['+255 754 123 459', '', 1, 1, 'Africa/Dar_es_Salaam', false],
    'student4' => ['+234 803 123 4567', '', 0, 1, 'Africa/Lagos', true],
    'student5' => ['+254 722 000 000', '', 1, 0, 'Africa/Nairobi', false],
    'student6' => ['', '0711 456 788', 1, 0, 'Africa/Nairobi', false],
    'student7' => ['+250 788 123 456', '', 1, 1, 'Africa/Kigali', false],
    'student8' => ['+27 82 123 4567', '', 0, 1, 'Africa/Johannesburg', false],
];
$userids = [];
foreach ($students as $username => [$phone, $mobile, $sms, $whatsapp, $tz, $quietnow]) {
    $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);
    $userids[$username] = (int) $user->id;
    $DB->update_record('user', (object) ['id' => $user->id, 'timezone' => $tz, 'phone2' => $mobile]);
    $e164 = $phone === '' ? '' : (new \message_africastalking\local\phone\normaliser())->normalise($phone);
    set_user_preference(recipient_preferences::PREF_PHONE, (string) $e164, $user->id);
    set_user_preference(recipient_preferences::PREF_SMS, $sms, $user->id);
    set_user_preference(recipient_preferences::PREF_WHATSAPP, $whatsapp, $user->id);
    if ($quietnow) {
        // A quiet window around "now" in the student's timezone, so the Outbox shows a held message.
        $local = new DateTime('now', new DateTimeZone($tz));
        $start = (clone $local)->modify('-1 hour')->format('H:00');
        $end = (clone $local)->modify('+2 hours')->format('H:00');
        set_user_preference(recipient_preferences::PREF_QUIETSTART, $start, $user->id);
        set_user_preference(recipient_preferences::PREF_QUIETEND, $end, $user->id);
    } else {
        set_user_preference(recipient_preferences::PREF_QUIETSTART, 'off', $user->id);
        set_user_preference(recipient_preferences::PREF_QUIETEND, 'off', $user->id);
    }
    cli_writeln(sprintf('  %-9s %-15s SMS:%s WhatsApp:%s %s', $username, $e164 ?: '(profile ' . $mobile . ')',
        $sms ? 'on ' : 'off', $whatsapp ? 'on ' : 'off', $tz));
}
\core\cron::reset_user_cache();

// 2. Reset: previous demo content and the demo students' Outbox rows.
[$insql, $inparams] = $DB->get_in_or_equal(array_values($userids));
$DB->delete_records_select(repository::TABLE, "userid $insql", $inparams);
$demoassignments = ['Business plan draft', 'Marketing mix reflection'];
foreach ($demoassignments as $name) {
    if ($old = $DB->get_record('assign', ['course' => $course->id, 'name' => $name])) {
        course_delete_module(get_coursemodule_from_instance('assign', $old->id, $course->id)->id);
    }
}
$newsforum = forum_get_course_forum($course->id, 'news');
$subject = 'Mid-semester exam timetable published';
foreach ($DB->get_records('forum_discussions', ['forum' => $newsforum->id, 'name' => $subject]) as $old) {
    forum_delete_discussion($old, false, $course, get_coursemodule_from_instance('forum', $newsforum->id), $newsforum);
}

/**
 * Create an assignment in the course.
 *
 * @param stdClass $course
 * @param string $name
 * @param int $duedate
 * @return assign
 */
function message_africastalking_seed_assignment(stdClass $course, string $name, int $duedate): assign {
    \core\session\manager::set_user(get_admin());
    $moduleinfo = create_module((object) [
        'modulename' => 'assign', 'course' => $course->id, 'section' => 1, 'visible' => 1, 'name' => $name,
        'introeditor' => ['text' => '<p>' . $name . '</p>', 'format' => FORMAT_HTML, 'itemid' => 0],
        'showdescription' => 0, 'alwaysshowdescription' => 1, 'submissiondrafts' => 0, 'requiresubmissionstatement' => 0,
        'sendnotifications' => 0, 'sendlatenotifications' => 0, 'sendstudentnotifications' => 1,
        'duedate' => $duedate, 'allowsubmissionsfromdate' => time() - 7 * DAYSECS, 'cutoffdate' => 0,
        'gradingduedate' => 0, 'grade' => 100, 'teamsubmission' => 0, 'requireallteammemberssubmit' => 0,
        'blindmarking' => 0, 'markingworkflow' => 0, 'markingallocation' => 0, 'attemptreopenmethod' => 'untilpass',
        'maxattempts' => -1, 'assignsubmission_onlinetext_enabled' => 1, 'assignsubmission_file_enabled' => 0,
        'assignfeedback_comments_enabled' => 1,
    ]);
    $cm = get_coursemodule_from_id('assign', $moduleinfo->coursemodule, 0, false, MUST_EXIST);
    return new assign(context_module::instance($cm->id), $cm, $course);
}

/**
 * Run the queued adhoc tasks of one class, synchronously, and remove them.
 *
 * @param string $classname
 * @return int Tasks run
 */
function message_africastalking_seed_run_adhoc(string $classname): int {
    global $DB;
    $count = 0;
    foreach ($DB->get_records('task_adhoc', ['classname' => '\\' . ltrim($classname, '\\')], 'id ASC') as $record) {
        $task = \core\task\manager::adhoc_task_from_record($record);
        ob_start();
        try {
            $task->execute();
        } finally {
            ob_end_clean();
        }
        $DB->delete_records('task_adhoc', ['id' => $record->id]);
        $count++;
    }
    return $count;
}

// 3a. Course announcement (forced-subscription Announcements forum), sent now.
\core\session\manager::set_user($teacher);
$discussion = (object) [
    'course' => $course->id, 'forum' => $newsforum->id, 'name' => $subject, 'subject' => $subject,
    'message' => '<p>The mid-semester exam timetable is on the course page. BUS101 sits on Monday 12 January, '
        . '09:00 to 11:00, online. Check your slot and tell me by Friday if you have a clash.</p>',
    'messageformat' => FORMAT_HTML, 'messagetrust' => 0, 'mailnow' => 1, 'groupid' => -1, 'timestart' => 0,
    'timeend' => 0, 'pinned' => 0, 'attachments' => null,
];
forum_add_discussion($discussion);
\core\session\manager::set_user(get_admin());
ob_start();
(new \mod_forum\task\cron_task())->execute();
ob_end_clean();
$n = message_africastalking_seed_run_adhoc(\mod_forum\task\send_user_notifications::class);
cli_writeln("Announcement posted; forum notifications sent to {$n} subscriber(s).");

// 3b. Grades released on "Business plan draft".
$assign = message_africastalking_seed_assignment($course, 'Business plan draft', time() - 2 * DAYSECS);
\core\session\manager::set_user($teacher);
foreach (['student1' => 72, 'student3' => 64, 'student5' => 58, 'student7' => 81] as $username => $grade) {
    $assign->save_grade($userids[$username], (object) [
        'grade' => $grade, 'attemptnumber' => -1, 'sendstudentnotifications' => 1,
        'assignfeedbackcomments_editor' => ['text' => 'Clear value proposition; strengthen the cash-flow forecast.',
            'format' => FORMAT_HTML],
    ]);
}
\core\session\manager::set_user(get_admin());
ob_start();
assign::cron();
ob_end_clean();
cli_writeln('Grades released on "Business plan draft" (assignment notifications sent).');

// 3c. "Due soon" reminder for "Marketing mix reflection" (due in 20 hours).
$reflection = message_africastalking_seed_assignment($course, 'Marketing mix reflection', time() + 20 * HOURSECS);
foreach (['student2', 'student4', 'student6', 'student8'] as $username) {
    $task = new \mod_assign\task\send_assignment_due_soon_notification_to_user();
    $task->set_custom_data(['assignmentid' => $reflection->get_instance()->id, 'userid' => $userids[$username]]);
    \core\task\manager::queue_adhoc_task($task);
}
$n = message_africastalking_seed_run_adhoc(\mod_assign\task\send_assignment_due_soon_notification_to_user::class);
cli_writeln("Due-soon reminders processed for {$n} student(s).");

// 3d. A direct message from the tutor.
foreach (['student1', 'student6'] as $username) {
    $message = new \core\message\message();
    $message->component = 'moodle';
    $message->name = 'instantmessage';
    $message->userfrom = $teacher;
    $message->userto = core_user::get_user($userids[$username]);
    $message->subject = 'Business plan feedback session';
    $message->fullmessage = 'Hi, I have 15-minute feedback slots on Thursday 2-4pm. Reply here to book one.';
    $message->fullmessageformat = FORMAT_PLAIN;
    $message->fullmessagehtml = '';
    $message->smallmessage = $message->fullmessage;
    $message->notification = 0;
    $message->courseid = $course->id;
    message_send($message);
}
// A longer Swahili message with an emoji: UCS-2, two SMS parts.
$message = new \core\message\message();
$message->component = 'moodle';
$message->name = 'instantmessage';
$message->userfrom = $teacher;
$message->userto = core_user::get_user($userids['student7']);
$message->subject = 'Hongera';
$message->fullmessage = 'Hongera Aline! 🎉 Mpango wako wa biashara ulikuwa bora darasani: 81/100. '
    . 'Tafadhali tuma muhtasari wa ukurasa mmoja kabla ya Ijumaa ili niushiriki na wenzako kama mfano.';
$message->fullmessageformat = FORMAT_PLAIN;
$message->fullmessagehtml = '';
$message->smallmessage = $message->fullmessage;
$message->notification = 0;
$message->courseid = $course->id;
message_send($message);
cli_writeln('Direct messages sent from teacher1.');

// 4. Queue task: retries, then the simulated delivery reports.
ob_start();
(new \message_africastalking\task\process_queue())->execute();
ob_end_clean();

$rows = $DB->get_records_select(repository::TABLE, "userid $insql", $inparams);
$counts = [];
foreach ($rows as $row) {
    $counts[$row->status] = ($counts[$row->status] ?? 0) + 1;
}
ksort($counts);
cli_writeln('Outbox: ' . count($rows) . ' message(s) for the demo students: ' . json_encode($counts));
cli_writeln('Open ' . (new moodle_url('/message/output/africastalking/outbox.php'))->out(false));
