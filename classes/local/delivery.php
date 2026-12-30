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
use message_africastalking\local\provider\outbound_message;
use message_africastalking\local\provider\registry;
use message_africastalking\local\provider\send_result;
use message_africastalking\local\transport\transport;

/**
 * Makes one delivery attempt for an outbox row and records the outcome (with retry backoff).
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delivery {
    /** @var int Longest wait between two attempts. */
    public const MAX_BACKOFF = 6 * HOURSECS;

    /**
     * Constructor.
     *
     * @param config $config
     * @param repository $repository
     * @param registry $registry
     * @param transport $transport
     * @param \core\clock $clock
     */
    public function __construct(
        /** @var config Settings. */
        private readonly config $config,
        /** @var repository Outbox. */
        private readonly repository $repository,
        /** @var registry Providers. */
        private readonly registry $registry,
        /** @var transport Transport. */
        private readonly transport $transport,
        /** @var \core\clock Clock. */
        private readonly \core\clock $clock,
    ) {
    }

    /**
     * Delay before attempt number $attempts + 1: base * 2^(attempts - 1), capped.
     *
     * @param int $attempts Attempts made so far (>= 1)
     * @param int $base Base delay in seconds
     * @return int seconds
     */
    public static function backoff(int $attempts, int $base): int {
        $exponent = max(0, min(20, $attempts - 1));
        return (int) min(self::MAX_BACKOFF, $base * (2 ** $exponent));
    }

    /**
     * Attempt delivery of a row.
     *
     * The caller must own the row: the immediate path inserts it as "sending", and the queue task is
     * a single scheduled-task instance (task lock), so one row is never attempted twice at once.
     *
     * @param \stdClass $row Outbox row
     * @param recipient_preferences|null $prefs Recipient preferences, for the quiet-hours re-check
     * @return string New status
     */
    public function attempt(\stdClass $row, ?recipient_preferences $prefs = null): string {
        $now = $this->clock->time();

        // Never wake someone up with a retry: re-check quiet hours at send time.
        if ($prefs !== null && $prefs->quiet_hours()->is_quiet($now)) {
            $this->repository->update((int) $row->id, [
                'status' => status::DEFERRED,
                'nextattempt' => $prefs->quiet_hours()->next_allowed($now),
            ], $now);
            return status::DEFERRED;
        }

        $provider = $this->registry->get((string) $row->provider);
        if ($provider === null) {
            $this->repository->update((int) $row->id, [
                'status' => status::FAILED,
                'lasterror' => 'Unknown provider ' . $row->provider,
            ], $now);
            return status::FAILED;
        }

        $attempts = (int) $row->attempts + 1;
        try {
            $result = $this->transport->send($provider, new outbound_message((int) $row->id, $row->recipient, $row->body));
        } catch (\Throwable $e) {
            // Unexpected transport bug: log it and treat it as transient so the queue retries.
            debugging('message_africastalking transport error: ' . $e->getMessage(), DEBUG_DEVELOPER);
            $result = send_result::transient(\core_text::substr($e->getMessage(), 0, 200));
        }

        $fields = ['attempts' => $attempts];
        switch ($result->outcome) {
            case send_result::ACCEPTED:
                $fields += [
                    'status' => status::SENT,
                    'providermsgid' => $result->providermsgid,
                    'providercost' => $result->providercost,
                    'timesent' => $now,
                    'lasterror' => null,
                ];
                break;
            case send_result::TRANSIENT:
                if ($attempts >= $this->config->max_attempts()) {
                    $fields += ['status' => status::FAILED,
                        'lasterror' => \core_text::substr(get_string(
                            'error:retriesexhausted',
                            'message_africastalking',
                            $result->error
                        ), 0, 255)];
                } else {
                    $fields += ['status' => status::RETRY,
                        'nextattempt' => $now + self::backoff($attempts, $this->config->retry_base()),
                        'lasterror' => \core_text::substr($result->error, 0, 255)];
                }
                break;
            default:
                $fields += ['status' => status::FAILED, 'lasterror' => \core_text::substr($result->error, 0, 255)];
        }
        $this->repository->update((int) $row->id, $fields, $now);
        return $fields['status'];
    }
}
