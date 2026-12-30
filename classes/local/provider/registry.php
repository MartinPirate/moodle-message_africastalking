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

namespace message_africastalking\local\provider;

use message_africastalking\local\config;

/**
 * Builds the configured providers. Add a provider here (and a setting section); nothing else changes.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class registry {
    /** @var provider[] By name. */
    private array $providers = [];

    /**
     * Constructor.
     *
     * @param provider[] $providers
     */
    public function __construct(array $providers) {
        foreach ($providers as $provider) {
            $this->providers[$provider->get_name()] = $provider;
        }
    }

    /**
     * Registry from the plugin settings.
     *
     * @param config $config
     * @return self
     */
    public static function from_config(config $config): self {
        return new self([
            new africastalking_sms(
                $config->get('at_username', 'sandbox'),
                $config->get('at_apikey'),
                $config->get('at_senderid'),
                $config->get('at_environment', 'sandbox') !== 'production',
            ),
            new africastalking_whatsapp(
                $config->get('at_username', 'sandbox'),
                $config->get('at_apikey'),
                $config->get('at_wanumber'),
                $config->get('at_whatsappurl', africastalking_whatsapp::DEFAULT_URL),
            ),
            new meta_whatsapp(
                $config->get('meta_phonenumberid'),
                $config->get('meta_accesstoken'),
                $config->get('meta_apiversion', 'v21.0'),
                $config->get('meta_appsecret'),
            ),
        ]);
    }

    /**
     * Provider by name.
     *
     * @param string $name
     * @return provider|null
     */
    public function get(string $name): ?provider {
        return $this->providers[$name] ?? null;
    }

    /**
     * All provider names.
     *
     * @return string[]
     */
    public function names(): array {
        return array_keys($this->providers);
    }
}
