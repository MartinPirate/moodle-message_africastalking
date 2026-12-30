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

use message_africastalking\local\dlr\callback_controller;
use message_africastalking\local\dlr\handler;
use message_africastalking\local\outbox\repository;
use message_africastalking\local\policy\daily_cap;
use message_africastalking\local\provider\registry;
use message_africastalking\local\simulator\report_generator;
use message_africastalking\local\text\composer;
use message_africastalking\local\text\segmenter;
use message_africastalking\local\text\truncator;
use message_africastalking\local\transport\transport;

/**
 * Composition root: wires the services from settings and the DI container.
 *
 * The transport and the clock come from Moodle's DI container, so tests swap them with
 * \core\di::set() and $this->mock_clock_with_frozen().
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class services {
    /**
     * Current settings.
     *
     * @return config
     */
    public static function config(): config {
        return new config();
    }

    /**
     * Outbox repository.
     *
     * @return repository
     */
    public static function repository(): repository {
        global $DB;
        return new repository($DB);
    }

    /**
     * Configured transport (simulator or live).
     *
     * @return transport
     */
    public static function transport(): transport {
        return \core\di::get(transport::class);
    }

    /**
     * Clock.
     *
     * @return \core\clock
     */
    public static function clock(): \core\clock {
        return \core\di::get(\core\clock::class);
    }

    /**
     * Delivery service.
     *
     * @param config|null $config
     * @return delivery
     */
    public static function delivery(?config $config = null): delivery {
        $config = $config ?? self::config();
        return new delivery($config, self::repository(), registry::from_config($config), self::transport(), self::clock());
    }

    /**
     * Dispatcher.
     *
     * @param config|null $config
     * @return dispatcher
     */
    public static function dispatcher(?config $config = null): dispatcher {
        $config = $config ?? self::config();
        $segmenter = new segmenter();
        $truncator = new truncator($segmenter);
        $transport = self::transport();
        $sitename = format_string(get_site()->shortname, true, ['context' => \context_system::instance(), 'escape' => false]);
        return new dispatcher(
            $config,
            self::repository(),
            new composer($config, $truncator, $sitename),
            $truncator,
            $segmenter,
            new cost_estimator($config->sms_costs(), $config->whatsapp_cost()),
            new daily_cap(self::repository(), $config->daily_cap()),
            self::delivery($config),
            $transport->is_simulated(),
            self::clock(),
        );
    }

    /**
     * Delivery-report handler.
     *
     * @return handler
     */
    public static function handler(): handler {
        return new handler(self::repository(), self::clock());
    }

    /**
     * Callback controller.
     *
     * @return callback_controller
     */
    public static function callback_controller(): callback_controller {
        $config = self::config();
        return new callback_controller($config, registry::from_config($config), self::handler());
    }

    /**
     * Simulator delivery-report generator.
     *
     * @return report_generator
     */
    public static function report_generator(): report_generator {
        return new report_generator(self::repository(), registry::from_config(self::config()), self::handler());
    }
}
