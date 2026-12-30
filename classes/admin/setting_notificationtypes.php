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

namespace message_africastalking\admin;

use message_africastalking\local\config;

/**
 * Multi-checkbox of every notification type (message provider), loaded lazily.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_notificationtypes extends \admin_setting_configmulticheckbox {
    /**
     * Constructor.
     *
     * @param string $name
     * @param string $visiblename
     * @param string $description
     */
    public function __construct($name, $visiblename, $description) {
        parent::__construct($name, $visiblename, $description, array_fill_keys(config::DEFAULT_TYPES, 1), null);
    }

    #[\Override]
    public function load_choices() {
        global $DB;
        if (is_array($this->choices)) {
            return true;
        }
        $this->choices = [];
        $providers = $DB->get_records('message_providers', null, 'component ASC, name ASC', 'id, component, name');
        foreach ($providers as $provider) {
            $key = $provider->component . '/' . $provider->name;
            $label = get_string_manager()->string_exists('messageprovider:' . $provider->name, $provider->component)
                ? get_string('messageprovider:' . $provider->name, $provider->component)
                : $provider->name;
            $componentname = $provider->component === 'moodle'
                ? get_string('coresystem')
                : get_string('pluginname', $provider->component);
            $this->choices[$key] = $componentname . ': ' . $label;
        }
        return true;
    }
}
