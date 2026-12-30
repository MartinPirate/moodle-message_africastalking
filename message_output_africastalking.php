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
 * SMS & WhatsApp message processor (Africa's Talking, Meta WhatsApp Cloud API).
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/message/output/lib.php');

use message_africastalking\local\config;
use message_africastalking\local\phone\normaliser;
use message_africastalking\local\policy\quiet_hours;
use message_africastalking\local\provider\registry;
use message_africastalking\local\recipient_preferences;
use message_africastalking\local\services;

/**
 * Sends Moodle notifications to students' phones by SMS and/or WhatsApp.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class message_output_africastalking extends message_output {
    /**
     * Process a message for one recipient.
     *
     * @param \stdClass $eventdata Message data (userto, component, name, subject, smallmessage...)
     * @return bool
     */
    public function send_message($eventdata) {
        $user = $this->full_user($eventdata->userto ?? null);
        if ($user === null || !$this->can_receive($user)) {
            return true;
        }
        try {
            $prefs = recipient_preferences::load($user, services::config());
            services::dispatcher()->dispatch($eventdata, $prefs);
        } catch (\Throwable $e) {
            debugging('message_africastalking: could not queue notification for user ' . $user->id . ': '
                . $e->getMessage(), DEBUG_NORMAL);
            return false;
        }
        return true;
    }

    /**
     * Whether a user may receive phone notifications at all.
     *
     * @param \stdClass $user
     * @return bool
     */
    private function can_receive(\stdClass $user): bool {
        if (!empty($user->deleted) || !empty($user->suspended) || ($user->auth ?? '') === 'nologin') {
            return false;
        }
        return has_capability('message/africastalking:receive', \context_system::instance(), $user);
    }

    /**
     * Full user record (the phone fields are needed).
     *
     * @param mixed $user
     * @return \stdClass|null
     */
    private function full_user($user): ?\stdClass {
        if (is_object($user) && property_exists($user, 'phone2') && property_exists($user, 'timezone')) {
            return $user;
        }
        $id = is_object($user) ? (int) ($user->id ?? 0) : (int) $user;
        if ($id <= 0) {
            return null;
        }
        return \core_user::get_user($id) ?: null;
    }

    /**
     * Load the user's settings into the preferences object used by config_form().
     *
     * @param \stdClass $preferences
     * @param int $userid
     */
    public function load_data(&$preferences, $userid) {
        $user = \core_user::get_user($userid);
        if (!$user) {
            return;
        }
        $config = services::config();
        $prefs = recipient_preferences::load($user, $config);
        $preferences->africastalking_phone = (string) get_user_preferences(recipient_preferences::PREF_PHONE, '', $user);
        $preferences->africastalking_profilephone = $prefs->phonefromprofile ? $prefs->phone : '';
        $preferences->africastalking_sms = $prefs->sms;
        $preferences->africastalking_whatsapp = $prefs->whatsapp;
        $rawstart = (string) get_user_preferences(recipient_preferences::PREF_QUIETSTART, '', $user);
        $preferences->africastalking_quietoff = $rawstart === 'off';
        $preferences->africastalking_quietstart = $prefs->quietstart ?: $config->default_quiet_start();
        $preferences->africastalking_quietend = $prefs->quietend ?: $config->default_quiet_end();
    }

    /**
     * Phone, channel opt-ins and quiet hours, shown in the notification preferences modal.
     *
     * @param \stdClass $preferences
     * @return string HTML
     */
    public function config_form($preferences) {
        global $OUTPUT;
        if (!$this->is_system_configured()) {
            return '';
        }
        $config = services::config();
        $channels = $config->enabled_channels();
        $hours = [];
        for ($m = 0; $m < 24 * 60; $m += 30) {
            $hours[] = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
        }
        $options = function (string $selected) use ($hours): array {
            return array_map(fn($h) => ['value' => $h, 'label' => $h, 'selected' => $h === $selected], $hours);
        };
        $cap = $config->daily_cap();
        return $OUTPUT->render_from_template('message_africastalking/config_form', [
            'phone' => $preferences->africastalking_phone ?? '',
            'profilephone' => $preferences->africastalking_profilephone ?? '',
            'countries' => implode(', ', array_map(
                fn($iso) => get_string($iso, 'countries') . ' (+' . normaliser::COUNTRIES[$iso][0] . ')',
                array_keys(normaliser::COUNTRIES)
            )),
            'smsallowed' => in_array(config::CHANNEL_SMS, $channels, true),
            'whatsappallowed' => in_array(config::CHANNEL_WHATSAPP, $channels, true),
            'sms' => !empty($preferences->africastalking_sms),
            'whatsapp' => !empty($preferences->africastalking_whatsapp),
            'quieton' => empty($preferences->africastalking_quietoff),
            'startoptions' => $options($preferences->africastalking_quietstart ?? $config->default_quiet_start()),
            'endoptions' => $options($preferences->africastalking_quietend ?? $config->default_quiet_end()),
            'cap' => $cap,
            'hascap' => $cap > 0,
            'maxsegments' => $config->sms_max_segments(),
        ]);
    }

    /**
     * Validate and save the form.
     *
     * @param \stdClass $form Submitted values
     * @param array $preferences Preferences to save (name => value)
     */
    public function process_form($form, &$preferences) {
        if (!isset($form->africastalking_form)) {
            return;
        }
        $config = services::config();
        $phone = trim((string) ($form->africastalking_phone ?? ''));
        if ($phone === '') {
            $preferences[recipient_preferences::PREF_PHONE] = '';
        } else {
            $e164 = (new normaliser($config->default_country()))->normalise($phone);
            if ($e164 === null) {
                throw new \moodle_exception('error:invalidphone', 'message_africastalking', '', s($phone));
            }
            $preferences[recipient_preferences::PREF_PHONE] = $e164;
        }
        $preferences[recipient_preferences::PREF_SMS] = empty($form->africastalking_sms) ? 0 : 1;
        $preferences[recipient_preferences::PREF_WHATSAPP] = empty($form->africastalking_whatsapp) ? 0 : 1;

        if (empty($form->africastalking_quieton)) {
            $preferences[recipient_preferences::PREF_QUIETSTART] = 'off';
            $preferences[recipient_preferences::PREF_QUIETEND] = 'off';
        } else {
            $start = (string) ($form->africastalking_quietstart ?? '');
            $end = (string) ($form->africastalking_quietend ?? '');
            if (quiet_hours::parse_time($start) === null || quiet_hours::parse_time($end) === null) {
                throw new \moodle_exception('error:invalidquiethours', 'message_africastalking');
            }
            $preferences[recipient_preferences::PREF_QUIETSTART] = $start;
            $preferences[recipient_preferences::PREF_QUIETEND] = $end;
        }
    }

    /**
     * At least one channel is enabled and, in live mode, its provider has credentials.
     *
     * @return bool
     */
    public function is_system_configured() {
        $config = services::config();
        $channels = $config->enabled_channels();
        if (!$channels) {
            return false;
        }
        if ($config->is_simulator()) {
            return true;
        }
        $registry = registry::from_config($config);
        foreach ($channels as $channel) {
            if ($registry->get($config->provider_for($channel))?->is_configured()) {
                return true;
            }
        }
        return false;
    }

    /**
     * The user has a valid number and opted into at least one enabled channel.
     *
     * @param \stdClass|null $user
     * @return bool
     */
    public function is_user_configured($user = null) {
        global $USER;
        $user = $this->full_user($user ?? $USER);
        if ($user === null) {
            return false;
        }
        $config = services::config();
        $prefs = recipient_preferences::load($user, $config);
        return $prefs->phone !== null && array_intersect($config->enabled_channels(), $prefs->channels());
    }

    /**
     * Allowed, and on by default once the user has opted into a channel (the opt-in is the consent).
     *
     * @return int
     */
    public function get_default_messaging_settings() {
        return MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED;
    }

    /**
     * Phone notifications are for real users only.
     *
     * @return bool
     */
    public function can_send_to_any_users() {
        return false;
    }
}
