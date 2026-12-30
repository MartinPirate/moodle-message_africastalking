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

use message_africastalking\local\phone\normaliser;
use message_africastalking\local\policy\quiet_hours;

/**
 * A user's phone number, channel opt-ins and quiet hours (stored as user preferences).
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class recipient_preferences {
    /** @var string Preference: E.164 phone number. */
    public const PREF_PHONE = 'message_processor_africastalking_phone';
    /** @var string Preference: SMS opt-in (0/1). */
    public const PREF_SMS = 'message_processor_africastalking_sms';
    /** @var string Preference: WhatsApp opt-in (0/1). */
    public const PREF_WHATSAPP = 'message_processor_africastalking_whatsapp';
    /** @var string Preference: quiet hours start "HH:MM" ('' = site default, 'off' = none). */
    public const PREF_QUIETSTART = 'message_processor_africastalking_quietstart';
    /** @var string Preference: quiet hours end "HH:MM". */
    public const PREF_QUIETEND = 'message_processor_africastalking_quietend';

    /** @var string[] All preference names (privacy export/delete). */
    public const ALL = [self::PREF_PHONE, self::PREF_SMS, self::PREF_WHATSAPP, self::PREF_QUIETSTART, self::PREF_QUIETEND];

    /**
     * Constructor.
     *
     * @param int $userid
     * @param string|null $phone E.164 or null
     * @param bool $phonefromprofile Whether the number came from the profile (fallback)
     * @param bool $sms
     * @param bool $whatsapp
     * @param string $quietstart
     * @param string $quietend
     * @param \DateTimeZone $timezone
     */
    public function __construct(
        /** @var int User id. */
        public readonly int $userid,
        /** @var string|null E.164 phone. */
        public readonly ?string $phone,
        /** @var bool Number taken from the profile. */
        public readonly bool $phonefromprofile,
        /** @var bool SMS opt-in. */
        public readonly bool $sms,
        /** @var bool WhatsApp opt-in. */
        public readonly bool $whatsapp,
        /** @var string Quiet start. */
        public readonly string $quietstart,
        /** @var string Quiet end. */
        public readonly string $quietend,
        /** @var \DateTimeZone Timezone. */
        public readonly \DateTimeZone $timezone,
    ) {
    }

    /**
     * Load for a user.
     *
     * @param \stdClass $user Must have id, phone1, phone2, timezone
     * @param config $config
     * @return self
     */
    public static function load(\stdClass $user, config $config): self {
        $normaliser = new normaliser($config->default_country());
        $phone = $normaliser->normalise(get_user_preferences(self::PREF_PHONE, '', $user));
        $fromprofile = false;
        if ($phone === null && $config->use_profile_phone()) {
            // Mobile first (phone2 is "Mobile phone" in the profile), then phone1.
            foreach ([$user->phone2 ?? '', $user->phone1 ?? ''] as $candidate) {
                $phone = $normaliser->normalise($candidate);
                if ($phone !== null) {
                    $fromprofile = true;
                    break;
                }
            }
        }

        $start = (string) get_user_preferences(self::PREF_QUIETSTART, '', $user);
        $end = (string) get_user_preferences(self::PREF_QUIETEND, '', $user);
        if ($start === 'off') {
            $start = $end = '';
        } else if ($start === '' || $end === '') {
            $start = $config->default_quiet_start();
            $end = $config->default_quiet_end();
        }

        return new self(
            (int) $user->id,
            $phone,
            $fromprofile,
            (bool) get_user_preferences(self::PREF_SMS, 0, $user),
            (bool) get_user_preferences(self::PREF_WHATSAPP, 0, $user),
            $start,
            $end,
            \core_date::get_user_timezone_object($user),
        );
    }

    /**
     * Channels the user opted into.
     *
     * @return string[]
     */
    public function channels(): array {
        $channels = [];
        if ($this->sms) {
            $channels[] = config::CHANNEL_SMS;
        }
        if ($this->whatsapp) {
            $channels[] = config::CHANNEL_WHATSAPP;
        }
        return $channels;
    }

    /**
     * Quiet hours policy for this user.
     *
     * @return quiet_hours
     */
    public function quiet_hours(): quiet_hours {
        return new quiet_hours($this->quietstart, $this->quietend, $this->timezone);
    }
}
