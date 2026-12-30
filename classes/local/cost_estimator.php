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

/**
 * Estimates what a message will cost before it is sent.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class cost_estimator {
    /**
     * Constructor.
     *
     * @param array $smscosts Cost per SMS part by ISO country
     * @param float $whatsappcost Cost per WhatsApp message
     */
    public function __construct(
        /** @var array<string, float> SMS rates. */
        private readonly array $smscosts,
        /** @var float WhatsApp rate. */
        private readonly float $whatsappcost,
    ) {
    }

    /**
     * Estimate for one message.
     *
     * @param string $channel config::CHANNEL_*
     * @param string $e164 Recipient
     * @param int $segments SMS parts (ignored for WhatsApp)
     * @return float
     */
    public function estimate(string $channel, string $e164, int $segments): float {
        if ($channel === config::CHANNEL_WHATSAPP) {
            return round($this->whatsappcost, 4);
        }
        $country = (new normaliser())->country_of($e164);
        $rate = $country !== null ? ($this->smscosts[$country] ?? 0.0) : 0.0;
        return round($rate * max(1, $segments), 4);
    }
}
