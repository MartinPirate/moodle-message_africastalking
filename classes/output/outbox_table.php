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

namespace message_africastalking\output;

use message_africastalking\local\outbox\repository;
use message_africastalking\local\outbox\status;
use message_africastalking\local\phone\normaliser;

/**
 * Outbox table (admin).
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class outbox_table extends \core_table\sql_table {
    /** @var bool Whether row actions (retry) are shown. */
    private bool $canmanage;
    /** @var bool Whether full phone numbers are shown. */
    private bool $showfull;

    /**
     * Constructor.
     *
     * @param \moodle_url $baseurl
     * @param string $statusfilter '' or a status
     * @param string $channelfilter '' or a channel
     * @param bool $canmanage
     * @param bool $showfull Show full phone numbers instead of masked ones
     */
    public function __construct(
        \moodle_url $baseurl,
        string $statusfilter,
        string $channelfilter,
        bool $canmanage,
        bool $showfull
    ) {
        parent::__construct('message_africastalking_outbox');
        $this->canmanage = $canmanage;
        $this->showfull = $showfull;

        $columns = ['timecreated', 'fullname', 'channel', 'recipient', 'eventtype', 'body', 'segments', 'costestimate',
            'status'];
        $headers = [
            get_string('col:time', 'message_africastalking'),
            get_string('user'),
            get_string('col:channel', 'message_africastalking'),
            get_string('col:recipient', 'message_africastalking'),
            get_string('col:notification', 'message_africastalking'),
            get_string('col:message', 'message_africastalking'),
            get_string('col:segments', 'message_africastalking'),
            get_string('col:cost', 'message_africastalking'),
            get_string('status'),
        ];
        if ($canmanage) {
            $columns[] = 'actions';
            $headers[] = '';
        }
        $this->define_columns($columns);
        $this->define_headers($headers);
        $this->define_baseurl($baseurl);
        $this->sortable(true, 'timecreated', SORT_DESC);
        $this->no_sorting('body');
        $this->no_sorting('actions');
        $this->collapsible(false);
        $this->set_attribute('class', 'generaltable message-africastalking-outbox');
        $this->column_class('segments', 'text-center');
        $this->column_class('costestimate', 'text-end text-nowrap');

        $userfields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $where = '1 = 1';
        $params = [];
        if ($statusfilter !== '' && in_array($statusfilter, status::ALL, true)) {
            $where .= ' AND o.status = :status';
            $params['status'] = $statusfilter;
        }
        if ($channelfilter === 'sms' || $channelfilter === 'whatsapp') {
            $where .= ' AND o.channel = :channel';
            $params['channel'] = $channelfilter;
        }
        $this->set_sql("o.*, $userfields", '{' . repository::TABLE . '} o JOIN {user} u ON u.id = o.userid', $where, $params);
        $this->set_count_sql('SELECT COUNT(1) FROM {' . repository::TABLE . '} o WHERE ' . $where, $params);
    }

    /**
     * Time column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_timecreated($row) {
        return \html_writer::span(
            userdate($row->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
            'text-nowrap'
        );
    }

    /**
     * User column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_fullname($row) {
        $url = new \moodle_url('/user/profile.php', ['id' => $row->userid]);
        return \html_writer::link($url, fullname($row));
    }

    /**
     * Channel column with provider.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_channel($row) {
        $icon = $row->channel === 'whatsapp' ? 'fa-whatsapp fa-brands' : 'fa-comment-sms fa-solid';
        $label = get_string('channel:' . $row->channel, 'message_africastalking');
        $provider = get_string('provider:' . $row->provider, 'message_africastalking');
        $sim = $row->simulated ? \html_writer::div(
            get_string('simulated', 'message_africastalking'),
            'badge rounded-pill bg-light text-dark border mt-1'
        ) : '';
        return \html_writer::div(\html_writer::tag('i', '', ['class' => 'icon fa ' . $icon . ' channel-' . $row->channel,
                'aria-hidden' => 'true']) . s($label), 'text-nowrap fw-semibold')
            . \html_writer::div(s($provider), 'small text-muted') . $sim;
    }

    /**
     * Recipient column (masked unless the viewer asked for full numbers).
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_recipient($row) {
        return \html_writer::span(
            s($this->showfull ? $row->recipient : normaliser::mask($row->recipient)),
            'font-monospace text-nowrap'
        );
    }

    /**
     * Notification type column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_eventtype($row) {
        $sm = get_string_manager();
        $label = $sm->string_exists('messageprovider:' . $row->eventtype, $row->component)
            ? get_string('messageprovider:' . $row->eventtype, $row->component) : $row->eventtype;
        return \html_writer::span(s($label), 'small');
    }

    /**
     * Message column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_body($row) {
        $meta = get_string('encoding:' . $row->encoding, 'message_africastalking') . ' · '
            . get_string('chars', 'message_africastalking', $row->charcount);
        if ($row->truncated) {
            $meta .= ' · ' . get_string('truncated', 'message_africastalking');
        }
        $error = '';
        if (!empty($row->lasterror) && in_array($row->status, [status::FAILED, status::RETRY, status::CAPPED], true)) {
            $error = \html_writer::div(s($row->lasterror), 'small text-danger mt-1');
        }
        return \html_writer::div(s($row->body), 'outbox-body') . \html_writer::div($meta, 'small text-muted mt-1') . $error;
    }

    /**
     * Segments column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_segments($row) {
        if ($row->channel !== 'sms') {
            return \html_writer::span('—', 'text-muted');
        }
        return \html_writer::span(
            (int) $row->segments,
            'badge rounded-pill bg-light text-dark border',
            ['title' => get_string('segmentscount', 'message_africastalking', (int) $row->segments)]
        );
    }

    /**
     * Cost column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_costestimate($row) {
        $out = s($row->currency) . ' ' . format_float($row->costestimate, 4);
        if (!empty($row->providercost)) {
            $out .= \html_writer::div(
                get_string('providercost', 'message_africastalking', s($row->providercost)),
                'small text-muted'
            );
        }
        return $out;
    }

    /**
     * Status column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_status($row) {
        $badge = \html_writer::span(
            get_string('status:' . $row->status, 'message_africastalking'),
            'badge ' . status::badge($row->status)
        );
        $detail = '';
        if ($row->status === status::DELIVERED && $row->timedelivered) {
            $detail = userdate($row->timedelivered, get_string('strftimetime', 'core_langconfig'));
        } else if (in_array($row->status, [status::RETRY, status::DEFERRED, status::QUEUED], true)) {
            $detail = get_string(
                'nextattempt',
                'message_africastalking',
                userdate($row->nextattempt, get_string('strftimedatetimeshort', 'core_langconfig'))
            );
        }
        if ((int) $row->attempts > 1) {
            $detail .= ($detail ? ' · ' : '') . get_string('attempts', 'message_africastalking', (int) $row->attempts);
        }
        return $badge . ($detail ? \html_writer::div($detail, 'small text-muted mt-1 text-nowrap') : '');
    }

    /**
     * Actions column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_actions($row) {
        global $OUTPUT;
        if (!in_array($row->status, [status::FAILED, status::RETRY, status::DEFERRED], true)) {
            return '';
        }
        $url = new \moodle_url($this->baseurl, ['action' => 'retry', 'id' => $row->id, 'sesskey' => sesskey()]);
        return $OUTPUT->action_icon($url, new \pix_icon('i/reload', get_string('retrynow', 'message_africastalking')));
    }
}
