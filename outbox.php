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
 * Admin Outbox: every SMS / WhatsApp message with its delivery state, segments and cost.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Resolve config.php also when the plugin is a symlinked dev checkout (__DIR__ is then the real path).
require(is_file(__DIR__ . '/../../../config.php') ? __DIR__ . '/../../../config.php'
    : dirname($_SERVER['SCRIPT_FILENAME'], 4) . '/config.php');
require_once($CFG->libdir . '/adminlib.php');

use message_africastalking\local\outbox\status;
use message_africastalking\local\services;

$statusfilter = optional_param('status', '', PARAM_ALPHA);
$channelfilter = optional_param('channel', '', PARAM_ALPHA);
$showfull = optional_param('full', 0, PARAM_BOOL);
$action = optional_param('action', '', PARAM_ALPHA);
$perpage = max(10, min(200, optional_param('perpage', 25, PARAM_INT)));

$context = context_system::instance();
$url = new moodle_url(
    '/message/output/africastalking/outbox.php',
    array_filter(['status' => $statusfilter, 'channel' => $channelfilter, 'full' => $showfull ?: null])
);

if (has_capability('moodle/site:config', $context)) {
    admin_externalpage_setup('message_africastalking_outbox', '', null, $url);
} else {
    require_login();
    require_capability('message/africastalking:viewoutbox', $context);
    $PAGE->set_context($context);
    $PAGE->set_url($url);
    $PAGE->set_pagelayout('admin');
    $PAGE->set_title(get_string('outbox', 'message_africastalking'));
    $PAGE->set_heading($SITE->fullname);
}
$canmanage = has_capability('message/africastalking:managequeue', $context);
$config = services::config();

if ($action !== '') {
    require_sesskey();
    require_capability('message/africastalking:managequeue', $context);
    $now = services::clock()->time();
    if ($action === 'retry') {
        $id = required_param('id', PARAM_INT);
        $row = services::repository()->get($id);
        if ($row && in_array($row->status, [status::FAILED, status::RETRY, status::DEFERRED], true)) {
            services::repository()->update($id, ['status' => status::RETRY, 'nextattempt' => $now, 'attempts' => 0,
                'lasterror' => null], $now);
            \core\notification::success(get_string('retryqueued', 'message_africastalking'));
        }
    } else if ($action === 'processqueue') {
        (new \message_africastalking\task\process_queue())->execute();
        \core\notification::success(get_string('queueprocessed', 'message_africastalking'));
    } else if ($action === 'simulatereports' && $config->is_simulator()) {
        $count = services::report_generator()->run();
        \core\notification::success(get_string('reportssimulated', 'message_africastalking', $count));
    }
    redirect(new moodle_url($url));
}


echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('outbox', 'message_africastalking'));

// Summary cards for the last 30 days.
$summary = services::repository()->summary_since(services::clock()->time() - 30 * DAYSECS);
$sent = $summary->total - $summary->capped;
$deliveredpct = $sent > 0 ? round(100 * $summary->delivered / $sent) : 0;
$filters = [];
foreach (array_merge([''], status::ALL) as $s) {
    $filters[] = [
        'label' => $s === '' ? get_string('all') : get_string('status:' . $s, 'message_africastalking'),
        'url' => (new moodle_url($url, ['status' => $s]))->out(false),
        'active' => $s === $statusfilter,
    ];
}
$channels = [];
foreach (
    ['' => get_string('allchannels', 'message_africastalking'), 'sms' => get_string('channel:sms', 'message_africastalking'),
        'whatsapp' => get_string('channel:whatsapp', 'message_africastalking')] as $value => $label
) {
    $channels[] = ['label' => $label, 'url' => (new moodle_url($url, ['channel' => $value]))->out(false),
        'active' => $value === $channelfilter];
}
echo $OUTPUT->render_from_template('message_africastalking/outbox_summary', [
    'simulator' => $config->is_simulator(),
    'total' => $summary->total,
    'delivered' => $summary->delivered,
    'deliveredpct' => $deliveredpct,
    'failed' => $summary->failed,
    'pending' => $summary->pending,
    'capped' => $summary->capped,
    'segments' => $summary->segments,
    'cost' => format_float($summary->cost, 2),
    'currency' => $config->currency(),
    'filters' => $filters,
    'channels' => $channels,
    'canmanage' => $canmanage,
    'processurl' => (new moodle_url($url, ['action' => 'processqueue', 'sesskey' => sesskey()]))->out(false),
    'simulateurl' => (new moodle_url($url, ['action' => 'simulatereports', 'sesskey' => sesskey()]))->out(false),
    'togglefullurl' => (new moodle_url($url, ['full' => $showfull ? 0 : 1]))->out(false),
    'showfull' => $showfull,
    'settingsurl' => (new moodle_url('/admin/settings.php', ['section' => 'messagesettingafricastalking']))->out(false),
]);

$table = new \message_africastalking\output\outbox_table($url, $statusfilter, $channelfilter, $canmanage, (bool) $showfull);
$table->out($perpage, false);

echo $OUTPUT->footer();
