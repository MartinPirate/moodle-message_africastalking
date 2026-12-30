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

namespace message_africastalking\local\outbox;

/**
 * Storage for outbox rows.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class repository {
    /** @var string Table name. */
    public const TABLE = 'message_africastalking_out';

    /**
     * Constructor.
     *
     * @param \moodle_database $db
     */
    public function __construct(
        /** @var \moodle_database Database. */
        private readonly \moodle_database $db,
    ) {
    }

    /**
     * Insert a row.
     *
     * @param \stdClass $row
     * @return int id
     */
    public function insert(\stdClass $row): int {
        return (int) $this->db->insert_record(self::TABLE, $row);
    }

    /**
     * Load a row.
     *
     * @param int $id
     * @return \stdClass|null
     */
    public function get(int $id): ?\stdClass {
        $row = $this->db->get_record(self::TABLE, ['id' => $id]);
        return $row ?: null;
    }

    /**
     * Update some fields of a row.
     *
     * @param int $id
     * @param array $fields
     * @param int $now
     */
    public function update(int $id, array $fields, int $now): void {
        $fields['id'] = $id;
        $fields['timemodified'] = $now;
        $this->db->update_record(self::TABLE, (object) $fields);
    }

    /**
     * Rows due for an attempt, oldest first.
     *
     * @param int $now
     * @param int $limit
     * @return \stdClass[]
     */
    public function find_due(int $now, int $limit): array {
        [$insql, $params] = $this->db->get_in_or_equal(status::DUE, SQL_PARAMS_NAMED);
        $params['now'] = $now;
        return array_values($this->db->get_records_select(
            self::TABLE,
            "status $insql AND nextattempt <= :now",
            $params,
            'nextattempt ASC, id ASC',
            '*',
            0,
            $limit
        ));
    }

    /**
     * Messages counted against the daily cap since a moment.
     *
     * @param int $userid
     * @param int $since
     * @return int
     */
    public function count_billable_since(int $userid, int $since): int {
        [$notinsql, $params] = $this->db->get_in_or_equal(status::NOT_BILLABLE, SQL_PARAMS_NAMED, 'st', false);
        $params['userid'] = $userid;
        $params['since'] = $since;
        return $this->db->count_records_select(
            self::TABLE,
            "userid = :userid AND timecreated >= :since AND status $notinsql",
            $params
        );
    }

    /**
     * Find a row by the id the provider gave it.
     *
     * @param string $provider
     * @param string $providermsgid
     * @return \stdClass|null
     */
    public function find_by_provider_id(string $provider, string $providermsgid): ?\stdClass {
        $rows = $this->db->get_records(
            self::TABLE,
            ['provider' => $provider, 'providermsgid' => $providermsgid],
            'id DESC',
            '*',
            0,
            1
        );
        return $rows ? reset($rows) : null;
    }

    /**
     * Rows stuck in "sending" (the process died mid-send) go back to retry.
     *
     * @param int $olderthan timemodified cut-off
     * @param int $now
     * @return int rows reset
     */
    public function reset_stale_sending(int $olderthan, int $now): int {
        $params = ['sending' => status::SENDING, 'cutoff' => $olderthan];
        $count = $this->db->count_records_select(self::TABLE, 'status = :sending AND timemodified < :cutoff', $params);
        if ($count > 0) {
            $this->db->execute(
                'UPDATE {' . self::TABLE . '} SET status = :retry, nextattempt = :now, timemodified = :now2
                                 WHERE status = :sending AND timemodified < :cutoff',
                $params + ['retry' => status::RETRY, 'now' => $now, 'now2' => $now]
            );
        }
        return $count;
    }

    /**
     * Sent rows from the simulator still waiting for a delivery report.
     *
     * @param int $limit
     * @return \stdClass[]
     */
    public function find_simulated_awaiting_report(int $limit): array {
        return array_values($this->db->get_records(
            self::TABLE,
            ['status' => status::SENT, 'simulated' => 1],
            'id ASC',
            '*',
            0,
            $limit
        ));
    }

    /**
     * Delete rows created before a moment.
     *
     * @param int $before
     * @return void
     */
    public function delete_older_than(int $before): void {
        $this->db->delete_records_select(self::TABLE, 'timecreated < :before', ['before' => $before]);
    }

    /**
     * Counters for the Outbox dashboard.
     *
     * @param int $since
     * @return \stdClass total, delivered, failed, pending, segments, cost
     */
    public function summary_since(int $since): \stdClass {
        $sql = "SELECT COUNT(1) AS total,
                       SUM(CASE WHEN status = :delivered THEN 1 ELSE 0 END) AS delivered,
                       SUM(CASE WHEN status = :failed THEN 1 ELSE 0 END) AS failed,
                       SUM(CASE WHEN status = :capped THEN 1 ELSE 0 END) AS capped,
                       SUM(CASE WHEN channel = :sms AND status <> :capped2 THEN segments ELSE 0 END) AS segments,
                       SUM(CASE WHEN status <> :capped3 THEN costestimate ELSE 0 END) AS cost
                  FROM {" . self::TABLE . "}
                 WHERE timecreated >= :since";
        $row = $this->db->get_record_sql($sql, [
            'delivered' => status::DELIVERED, 'failed' => status::FAILED, 'capped' => status::CAPPED,
            'capped2' => status::CAPPED, 'capped3' => status::CAPPED, 'sms' => 'sms', 'since' => $since,
        ]);
        $result = new \stdClass();
        foreach (['total', 'delivered', 'failed', 'capped', 'segments'] as $field) {
            $result->$field = (int) ($row->$field ?? 0);
        }
        $result->cost = (float) ($row->cost ?? 0);
        $result->pending = max(0, $result->total - $result->delivered - $result->failed - $result->capped);
        return $result;
    }
}
