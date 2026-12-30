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

namespace message_africastalking\task;

use message_africastalking\local\outbox\status;
use message_africastalking\local\recipient_preferences;
use message_africastalking\local\services;

/**
 * Sends queued, deferred (quiet hours over) and retry-due messages.
 *
 * Scheduled tasks never run concurrently with themselves (task lock), so a row is only attempted
 * by one process at a time. Rows stuck in "sending" after a crash go back to retry.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class process_queue extends \core\task\scheduled_task {
    /** @var int Rows per run. */
    public const BATCH = 500;
    /** @var int A row "sending" for longer than this is considered abandoned. */
    public const STALE_AFTER = 15 * MINSECS;

    #[\Override]
    public function get_name() {
        return get_string('task:processqueue', 'message_africastalking');
    }

    #[\Override]
    public function execute() {
        $config = services::config();
        $repository = services::repository();
        $clock = services::clock();
        $now = $clock->time();

        $reset = $repository->reset_stale_sending($now - self::STALE_AFTER, $now);
        if ($reset) {
            mtrace("Reset {$reset} stale message(s) to retry.");
        }

        $delivery = services::delivery($config);
        $counts = [];
        $prefscache = [];
        foreach ($repository->find_due($now, self::BATCH) as $row) {
            $user = \core_user::get_user((int) $row->userid);
            if (!$user || $user->deleted || $user->suspended) {
                $repository->update((int) $row->id, [
                    'status' => status::FAILED, 'lasterror' => 'Recipient no longer active',
                ], $now);
                $counts[status::FAILED] = ($counts[status::FAILED] ?? 0) + 1;
                continue;
            }
            $prefscache[$user->id] ??= recipient_preferences::load($user, $config);
            $repository->update((int) $row->id, ['status' => status::SENDING], $now);
            $row->status = status::SENDING;
            $new = $delivery->attempt($row, $prefscache[$user->id]);
            $counts[$new] = ($counts[$new] ?? 0) + 1;
        }
        foreach ($counts as $state => $count) {
            mtrace("  {$state}: {$count}");
        }

        // In simulator mode the "provider" also sends its delivery reports.
        if ($config->is_simulator()) {
            $updated = services::report_generator()->run();
            if ($updated) {
                mtrace("Simulated {$updated} delivery report(s).");
            }
        }
    }
}
