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

namespace message_africastalking\local\text;

use message_africastalking\local\config;

/**
 * Turns a Moodle notification into short plain text for a phone.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class composer {
    /**
     * Constructor.
     *
     * @param config $config
     * @param truncator $truncator
     * @param string $sitename Short site name used as prefix
     */
    public function __construct(
        /** @var config Settings. */
        private readonly config $config,
        /** @var truncator Truncation and GSM helpers. */
        private readonly truncator $truncator,
        /** @var string Site short name. */
        private readonly string $sitename,
    ) {
    }

    /**
     * Compose the body (before truncation).
     *
     * @param \stdClass $eventdata Message data passed to the processor
     * @param string $channel
     * @return string
     */
    public function compose(\stdClass $eventdata, string $channel): string {
        $text = '';
        // A component may provide a dedicated SMS text (core_message "fullmessagesms").
        if ($channel === config::CHANNEL_SMS && !empty($eventdata->fullmessagesms)) {
            $text = (string) $eventdata->fullmessagesms;
        }
        foreach (['smallmessage', 'subject', 'fullmessage'] as $field) {
            if (trim($text) === '' && !empty($eventdata->$field)) {
                $text = (string) $eventdata->$field;
            }
        }
        $text = self::plain($text);

        if ($this->config->include_site_name() && $this->sitename !== '') {
            $text = $this->sitename . ': ' . $text;
        }
        if ($this->config->include_link($channel) && !empty($eventdata->contexturl)) {
            $url = $eventdata->contexturl instanceof \moodle_url
                ? $eventdata->contexturl->out(false) : (string) $eventdata->contexturl;
            if (clean_param($url, PARAM_URL) !== '') {
                $text .= ' ' . $url;
            }
        }
        if ($channel === config::CHANNEL_SMS && $this->config->gsm_friendly()) {
            $text = $this->truncator->gsm_friendly($text);
        }
        return $text;
    }

    /**
     * HTML/markup to a single line of plain text.
     *
     * @param string $text
     * @return string
     */
    public static function plain(string $text): string {
        if ($text !== strip_tags($text)) {
            $text = html_to_text($text, 0, false);
        }
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text);
        return trim($text);
    }
}
