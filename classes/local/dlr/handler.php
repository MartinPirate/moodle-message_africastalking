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

namespace message_africastalking\local\dlr;

use message_africastalking\local\outbox\repository;
use message_africastalking\local\outbox\status;
use message_africastalking\local\provider\delivery_report;

/**
 * Applies delivery reports to outbox rows.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class handler {
    /**
     * Constructor.
     *
     * @param repository $repository
     * @param \core\clock $clock
     */
    public function __construct(
        /** @var repository Outbox. */
        private readonly repository $repository,
        /** @var \core\clock Clock. */
        private readonly \core\clock $clock,
    ) {
    }

    /**
     * Apply reports from one provider.
     *
     * @param string $provider Provider name (reports only match that provider's rows)
     * @param delivery_report[] $reports
     * @return array{updated: int, ignored: int, unknown: int}
     */
    public function apply(string $provider, array $reports): array {
        $counts = ['updated' => 0, 'ignored' => 0, 'unknown' => 0];
        $now = $this->clock->time();
        foreach ($reports as $report) {
            $row = $this->repository->find_by_provider_id($provider, $report->providermsgid);
            if ($row === null) {
                $counts['unknown']++;
                continue;
            }
            if (!status::can_transition($row->status, $report->status)) {
                $counts['ignored']++;
                continue;
            }
            $fields = ['status' => $report->status];
            if ($report->status === status::DELIVERED) {
                $fields['timedelivered'] = $now;
                $fields['lasterror'] = null;
            } else if ($report->status === status::FAILED) {
                $fields['lasterror'] = \core_text::substr($report->reason !== '' ? $report->reason : 'Failed', 0, 255);
            }
            $this->repository->update((int) $row->id, $fields, $now);
            $counts['updated']++;
        }
        return $counts;
    }
}
