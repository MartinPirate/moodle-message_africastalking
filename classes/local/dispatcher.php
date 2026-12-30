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

use message_africastalking\local\outbox\repository;
use message_africastalking\local\outbox\status;
use message_africastalking\local\policy\daily_cap;
use message_africastalking\local\text\composer;
use message_africastalking\local\text\segmenter;
use message_africastalking\local\text\truncator;

/**
 * Turns one Moodle notification for one user into outbox rows (one per opted-in channel).
 *
 * Order of checks: admin allows the type and channel, the user opted in and has a valid number,
 * daily cap (recorded as "capped"), quiet hours (recorded as "deferred"), then the first attempt.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dispatcher {
    /**
     * Constructor.
     *
     * @param config $config
     * @param repository $repository
     * @param composer $composer
     * @param truncator $truncator
     * @param segmenter $segmenter
     * @param cost_estimator $estimator
     * @param daily_cap $dailycap
     * @param delivery $delivery
     * @param bool $simulated Whether the transport only simulates
     * @param \core\clock $clock
     */
    public function __construct(
        /** @var config Settings. */
        private readonly config $config,
        /** @var repository Outbox. */
        private readonly repository $repository,
        /** @var composer Text composer. */
        private readonly composer $composer,
        /** @var truncator Truncation. */
        private readonly truncator $truncator,
        /** @var segmenter SMS analysis. */
        private readonly segmenter $segmenter,
        /** @var cost_estimator Cost estimates. */
        private readonly cost_estimator $estimator,
        /** @var daily_cap Daily cap. */
        private readonly daily_cap $dailycap,
        /** @var delivery Delivery attempts. */
        private readonly delivery $delivery,
        /** @var bool Simulated transport. */
        private readonly bool $simulated,
        /** @var \core\clock Clock. */
        private readonly \core\clock $clock,
    ) {
    }

    /**
     * Channels a user would receive this notification on (admin and user settings combined).
     *
     * @param \stdClass $eventdata
     * @param recipient_preferences $prefs
     * @return string[]
     */
    public function channels_for(\stdClass $eventdata, recipient_preferences $prefs): array {
        if ($prefs->phone === null || !$this->config->is_type_allowed((string) $eventdata->component, (string) $eventdata->name)) {
            return [];
        }
        return array_values(array_intersect($this->config->enabled_channels(), $prefs->channels()));
    }

    /**
     * Queue (and, unless deferred, attempt) the notification for every channel the user wants.
     *
     * @param \stdClass $eventdata Data passed to message_output::send_message()
     * @param recipient_preferences $prefs
     * @return int[] Outbox ids created
     */
    public function dispatch(\stdClass $eventdata, recipient_preferences $prefs): array {
        $ids = [];
        foreach ($this->channels_for($eventdata, $prefs) as $channel) {
            $ids[] = $this->dispatch_channel($eventdata, $prefs, $channel);
        }
        return $ids;
    }

    /**
     * Prepare and record one channel.
     *
     * @param \stdClass $eventdata
     * @param recipient_preferences $prefs
     * @param string $channel
     * @return int Outbox id
     */
    private function dispatch_channel(\stdClass $eventdata, recipient_preferences $prefs, string $channel): int {
        $now = $this->clock->time();
        $text = $this->composer->compose($eventdata, $channel);

        if ($channel === config::CHANNEL_SMS) {
            [$body, $truncated] = $this->truncator->fit_sms($text, $this->config->sms_max_segments());
            $info = $this->segmenter->analyse($body);
            $encoding = $info->encoding;
            $units = $info->units;
            $segments = $info->segments;
        } else {
            [$body, $truncated] = $this->truncator->fit_chars($text, $this->config->whatsapp_max_chars());
            $encoding = 'utf8';
            $units = \core_text::strlen($body);
            $segments = 1;
        }

        $row = (object) [
            'userid' => $prefs->userid,
            'channel' => $channel,
            'provider' => $this->config->provider_for($channel),
            'simulated' => $this->simulated ? 1 : 0,
            'recipient' => $prefs->phone,
            'component' => \core_text::substr((string) $eventdata->component, 0, 100),
            'eventtype' => \core_text::substr((string) $eventdata->name, 0, 100),
            'notificationid' => !empty($eventdata->savedmessageid) ? (int) $eventdata->savedmessageid : null,
            'body' => $body,
            'encoding' => $encoding,
            'charcount' => $units,
            'segments' => $segments,
            'truncated' => $truncated ? 1 : 0,
            'costestimate' => $this->estimator->estimate($channel, $prefs->phone, $segments),
            'currency' => $this->config->currency(),
            'attempts' => 0,
            'nextattempt' => $now,
            'timecreated' => $now,
            'timemodified' => $now,
        ];

        $quiet = $prefs->quiet_hours();
        if ($this->dailycap->is_reached($prefs->userid, $now, $prefs->timezone)) {
            $row->status = status::CAPPED;
            $row->costestimate = 0;
            $row->lasterror = get_string('error:dailycap', 'message_africastalking', $this->config->daily_cap());
            return $this->repository->insert($row);
        }
        if ($quiet->is_quiet($now)) {
            $row->status = status::DEFERRED;
            $row->nextattempt = $quiet->next_allowed($now);
            return $this->repository->insert($row);
        }
        if (!$this->config->deliver_immediately()) {
            $row->status = status::QUEUED;
            return $this->repository->insert($row);
        }

        // Inserted as "sending" so the queue task never picks it up while we attempt it here.
        $row->status = status::SENDING;
        $row->id = $this->repository->insert($row);
        $this->delivery->attempt($row);
        return (int) $row->id;
    }
}
