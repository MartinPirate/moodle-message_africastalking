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

namespace message_africastalking\local\simulator;

use message_africastalking\local\dlr\handler;
use message_africastalking\local\outbox\repository;
use message_africastalking\local\provider\registry;
use message_africastalking\local\provider\simulatable;
use message_africastalking\local\transport\simulator_transport;

/**
 * Plays the provider's side of delivery reports for simulated messages.
 *
 * For each simulated "sent" row it asks the provider what its callback would look like, then
 * feeds that through the provider's real callback parser and the real handler.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_generator {
    /**
     * Constructor.
     *
     * @param repository $repository
     * @param registry $registry
     * @param handler $handler
     */
    public function __construct(
        /** @var repository Outbox. */
        private readonly repository $repository,
        /** @var registry Providers. */
        private readonly registry $registry,
        /** @var handler Delivery report handler. */
        private readonly handler $handler,
    ) {
    }

    /**
     * Generate and apply reports.
     *
     * @param int $limit
     * @return int Rows updated
     */
    public function run(int $limit = 500): int {
        $updated = 0;
        foreach ($this->repository->find_simulated_awaiting_report($limit) as $row) {
            $provider = $this->registry->get($row->provider);
            if (!$provider instanceof simulatable || empty($row->providermsgid)) {
                continue;
            }
            [$params, $raw] = $provider->simulate_delivery_report(
                $row->providermsgid,
                $row->recipient,
                simulator_transport::will_deliver($row->recipient)
            );
            $counts = $this->handler->apply($provider->get_name(), $provider->parse_delivery_reports($params, $raw));
            $updated += $counts['updated'];
        }
        return $updated;
    }
}
