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

/**
 * Typed, bounded access to the plugin settings.
 *
 * Every numeric setting is clamped here, so a bad value typed into the admin form cannot
 * produce a 0-second retry loop or a 500-part SMS.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config {
    /** @var string Simulator mode: no network call, messages are only recorded. */
    public const MODE_SIMULATOR = 'simulator';
    /** @var string Live mode: real HTTP calls to the providers. */
    public const MODE_LIVE = 'live';

    /** @var string SMS channel. */
    public const CHANNEL_SMS = 'sms';
    /** @var string WhatsApp channel. */
    public const CHANNEL_WHATSAPP = 'whatsapp';

    /** @var array Default notification types sent to phones (component/name). */
    public const DEFAULT_TYPES = [
        'mod_assign/assign_notification',
        'mod_assign/assign_due_soon',
        'mod_assign/assign_overdue',
        'mod_forum/posts',
        'moodle/gradenotifications',
        'moodle/instantmessage',
    ];

    /** @var array Default per-segment SMS cost estimates (USD) by country. Placeholders: use your rate card. */
    public const DEFAULT_SMS_COSTS = "KE=0.0065\nNG=0.0230\nUG=0.0180\nTZ=0.0150\nRW=0.0150\nZA=0.0200\nGH=0.0280";

    /** @var \stdClass Raw settings. */
    private \stdClass $raw;

    /**
     * Constructor.
     *
     * @param \stdClass|null $raw Settings (null = load with get_config)
     */
    public function __construct(?\stdClass $raw = null) {
        $this->raw = $raw ?? (object) get_config('message_africastalking');
    }

    /**
     * Raw string setting.
     *
     * @param string $name
     * @param string $default
     * @return string
     */
    public function get(string $name, string $default = ''): string {
        return isset($this->raw->$name) ? trim((string) $this->raw->$name) : $default;
    }

    /**
     * Integer setting clamped to a range.
     *
     * @param string $name
     * @param int $default
     * @param int $min
     * @param int $max
     * @return int
     */
    private function int(string $name, int $default, int $min, int $max): int {
        $value = isset($this->raw->$name) && is_numeric($this->raw->$name) ? (int) $this->raw->$name : $default;
        return max($min, min($max, $value));
    }

    /**
     * Mode: simulator (default) or live.
     *
     * @return string
     */
    public function mode(): string {
        return $this->get('mode', self::MODE_SIMULATOR) === self::MODE_LIVE ? self::MODE_LIVE : self::MODE_SIMULATOR;
    }

    /**
     * Whether messages are only simulated.
     *
     * @return bool
     */
    public function is_simulator(): bool {
        return $this->mode() === self::MODE_SIMULATOR;
    }

    /**
     * Channels the admin allows.
     *
     * @return string[]
     */
    public function enabled_channels(): array {
        $channels = [];
        if ($this->get('channel_sms', '1') === '1') {
            $channels[] = self::CHANNEL_SMS;
        }
        if ($this->get('channel_whatsapp', '1') === '1') {
            $channels[] = self::CHANNEL_WHATSAPP;
        }
        return $channels;
    }

    /**
     * Provider used for a channel.
     *
     * @param string $channel
     * @return string
     */
    public function provider_for(string $channel): string {
        if ($channel === self::CHANNEL_SMS) {
            return 'africastalking_sms';
        }
        $provider = $this->get('whatsappprovider', 'meta_whatsapp');
        return in_array($provider, ['meta_whatsapp', 'africastalking_whatsapp'], true) ? $provider : 'meta_whatsapp';
    }

    /**
     * Notification types (component/name) allowed to go to phones.
     *
     * @return string[]
     */
    public function allowed_types(): array {
        if (!isset($this->raw->allowedtypes)) {
            return self::DEFAULT_TYPES;
        }
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->raw->allowedtypes))));
    }

    /**
     * Whether a notification type may be sent.
     *
     * @param string $component
     * @param string $name
     * @return bool
     */
    public function is_type_allowed(string $component, string $name): bool {
        return in_array($component . '/' . $name, $this->allowed_types(), true);
    }

    /**
     * Max SMS parts per message (1..10).
     *
     * @return int
     */
    public function sms_max_segments(): int {
        return $this->int('smsmaxsegments', 2, 1, 10);
    }

    /**
     * Max WhatsApp characters (WhatsApp allows 4096 for a text body).
     *
     * @return int
     */
    public function whatsapp_max_chars(): int {
        return $this->int('whatsappmaxchars', 1000, 100, 4096);
    }

    /**
     * Whether typographic punctuation is replaced to stay in GSM-7.
     *
     * @return bool
     */
    public function gsm_friendly(): bool {
        return $this->get('gsmfriendly', '1') === '1';
    }

    /**
     * Whether the site short name prefixes every message.
     *
     * @return bool
     */
    public function include_site_name(): bool {
        return $this->get('includesitename', '1') === '1';
    }

    /**
     * Whether the notification link is appended for a channel.
     *
     * @param string $channel
     * @return bool
     */
    public function include_link(string $channel): bool {
        return $channel === self::CHANNEL_SMS
            ? $this->get('includelink_sms', '0') === '1'
            : $this->get('includelink_whatsapp', '1') === '1';
    }

    /**
     * Default country for numbers typed without a country code.
     *
     * @return string
     */
    public function default_country(): string {
        return strtoupper($this->get('defaultcountry', 'KE'));
    }

    /**
     * Whether the profile mobile/phone is used when the user did not enter a number.
     *
     * @return bool
     */
    public function use_profile_phone(): bool {
        return $this->get('useprofilephone', '1') === '1';
    }

    /**
     * Max messages per user per local day (0 = unlimited).
     *
     * @return int
     */
    public function daily_cap(): int {
        return $this->int('dailycap', 5, 0, 1000);
    }

    /**
     * Site default quiet hours start ("HH:MM" or '' for none).
     *
     * @return string
     */
    public function default_quiet_start(): string {
        return $this->get('quietstart', '21:00');
    }

    /**
     * Site default quiet hours end ("HH:MM" or '').
     *
     * @return string
     */
    public function default_quiet_end(): string {
        return $this->get('quietend', '06:30');
    }

    /**
     * Whether to send as soon as the notification fires (otherwise the queue task sends).
     *
     * @return bool
     */
    public function deliver_immediately(): bool {
        return $this->get('deliverimmediately', '1') === '1';
    }

    /**
     * Max delivery attempts before a message is marked failed (1..10).
     *
     * @return int
     */
    public function max_attempts(): int {
        return $this->int('maxattempts', 5, 1, 10);
    }

    /**
     * Base retry delay in seconds; doubled on every attempt (30s..1h).
     *
     * @return int
     */
    public function retry_base(): int {
        return $this->int('retrybase', 60, 30, HOURSECS);
    }

    /**
     * Days outbox rows are kept (7..3650).
     *
     * @return int
     */
    public function retention_days(): int {
        return $this->int('retentiondays', 180, 7, 3650);
    }

    /**
     * Currency code used for estimates.
     *
     * @return string
     */
    public function currency(): string {
        $currency = strtoupper($this->get('currency', 'USD'));
        return preg_match('/^[A-Z]{3}$/', $currency) ? $currency : 'USD';
    }

    /**
     * SMS cost per part by country, parsed from "KE=0.0065" lines.
     *
     * @return array<string, float>
     */
    public function sms_costs(): array {
        $costs = [];
        foreach (preg_split('/[\r\n]+/', $this->get('smscosts', self::DEFAULT_SMS_COSTS)) as $line) {
            if (preg_match('/^\s*([A-Za-z]{2})\s*[=:]\s*([0-9]+(?:\.[0-9]+)?)\s*$/', $line, $m)) {
                $costs[strtoupper($m[1])] = min(100.0, (float) $m[2]);
            }
        }
        return $costs;
    }

    /**
     * WhatsApp cost estimate per message.
     *
     * @return float
     */
    public function whatsapp_cost(): float {
        $value = $this->get('whatsappcost', '0.0100');
        return is_numeric($value) ? max(0.0, min(100.0, (float) $value)) : 0.0;
    }

    /**
     * Shared secret delivery-report callbacks must present.
     *
     * @return string
     */
    public function callback_token(): string {
        return $this->get('callbacktoken');
    }
}
