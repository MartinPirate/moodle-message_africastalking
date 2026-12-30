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

use message_africastalking\local\services;

/**
 * Deletes outbox rows older than the retention period (phone numbers are personal data).
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class purge_outbox extends \core\task\scheduled_task {
    #[\Override]
    public function get_name() {
        return get_string('task:purgeoutbox', 'message_africastalking');
    }

    #[\Override]
    public function execute() {
        $days = services::config()->retention_days();
        services::repository()->delete_older_than(services::clock()->time() - $days * DAYSECS);
    }
}
