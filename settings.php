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
 * Admin settings for message_africastalking.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

use message_africastalking\local\config;
use message_africastalking\local\phone\normaliser;

$ADMIN->add('messaging', new admin_externalpage(
    'message_africastalking_outbox',
    get_string('outbox', 'message_africastalking'),
    new moodle_url('/message/output/africastalking/outbox.php'),
    'message/africastalking:viewoutbox'
));

if ($ADMIN->fulltree) {
    $p = 'message_africastalking';
    $outboxurl = new moodle_url('/message/output/africastalking/outbox.php');
    $settings->add(new admin_setting_heading(
        "$p/intro",
        '',
        html_writer::div(get_string('settings:intro', $p, $outboxurl->out()), 'alert alert-info')
    ));

    // General.
    $settings->add(new admin_setting_heading("$p/general", get_string('settings:general', $p), ''));
    $settings->add(new admin_setting_configselect(
        "$p/mode",
        get_string('settings:mode', $p),
        get_string('settings:mode_desc', $p),
        config::MODE_SIMULATOR,
        [
            config::MODE_SIMULATOR => get_string('settings:mode_simulator', $p),
            config::MODE_LIVE => get_string('settings:mode_live', $p),
        ]
    ));
    $settings->add(new admin_setting_configcheckbox(
        "$p/channel_sms",
        get_string('settings:channel_sms', $p),
        get_string('settings:channel_sms_desc', $p),
        1
    ));
    $settings->add(new admin_setting_configcheckbox(
        "$p/channel_whatsapp",
        get_string('settings:channel_whatsapp', $p),
        get_string('settings:channel_whatsapp_desc', $p),
        1
    ));
    $settings->add(new admin_setting_configselect(
        "$p/whatsappprovider",
        get_string('settings:whatsappprovider', $p),
        get_string('settings:whatsappprovider_desc', $p),
        'meta_whatsapp',
        [
            'meta_whatsapp' => get_string('provider:meta_whatsapp', $p),
            'africastalking_whatsapp' => get_string('provider:africastalking_whatsapp', $p),
        ]
    ));

    // Africa's Talking.
    $settings->add(new admin_setting_heading("$p/at", get_string('settings:at', $p), get_string('settings:at_desc', $p)));
    $settings->add(new admin_setting_configselect(
        "$p/at_environment",
        get_string('settings:at_environment', $p),
        get_string('settings:at_environment_desc', $p),
        'sandbox',
        [
            'sandbox' => get_string('settings:at_sandbox', $p),
            'production' => get_string('settings:at_production', $p),
        ]
    ));
    $settings->add(new admin_setting_configtext(
        "$p/at_username",
        get_string('settings:at_username', $p),
        get_string('settings:at_username_desc', $p),
        'sandbox',
        PARAM_ALPHANUMEXT
    ));
    $settings->add(new admin_setting_configpasswordunmask(
        "$p/at_apikey",
        get_string('settings:at_apikey', $p),
        get_string('settings:at_apikey_desc', $p),
        ''
    ));
    $settings->add(new admin_setting_configtext(
        "$p/at_senderid",
        get_string('settings:at_senderid', $p),
        get_string('settings:at_senderid_desc', $p),
        '',
        '/^[A-Za-z0-9 ]{0,11}$/'
    ));
    $settings->add(new admin_setting_configtext(
        "$p/at_wanumber",
        get_string('settings:at_wanumber', $p),
        get_string('settings:at_wanumber_desc', $p),
        '',
        '/^(\+\d{8,15})?$/'
    ));
    $settings->add(new admin_setting_configtext(
        "$p/at_whatsappurl",
        get_string('settings:at_whatsappurl', $p),
        get_string('settings:at_whatsappurl_desc', $p),
        \message_africastalking\local\provider\africastalking_whatsapp::DEFAULT_URL,
        PARAM_URL
    ));

    // Meta WhatsApp Cloud API.
    $settings->add(new admin_setting_heading("$p/meta", get_string('settings:meta', $p), get_string('settings:meta_desc', $p)));
    $settings->add(new admin_setting_configtext(
        "$p/meta_phonenumberid",
        get_string('settings:meta_phonenumberid', $p),
        get_string('settings:meta_phonenumberid_desc', $p),
        '',
        '/^\d{0,30}$/'
    ));
    $settings->add(new admin_setting_configpasswordunmask(
        "$p/meta_accesstoken",
        get_string('settings:meta_accesstoken', $p),
        get_string('settings:meta_accesstoken_desc', $p),
        ''
    ));
    $settings->add(new admin_setting_configtext(
        "$p/meta_apiversion",
        get_string('settings:meta_apiversion', $p),
        get_string('settings:meta_apiversion_desc', $p),
        'v21.0',
        '/^v\d+\.\d+$/'
    ));
    $settings->add(new admin_setting_configpasswordunmask(
        "$p/meta_appsecret",
        get_string('settings:meta_appsecret', $p),
        get_string('settings:meta_appsecret_desc', $p),
        ''
    ));
    $settings->add(new admin_setting_configtext(
        "$p/meta_verifytoken",
        get_string('settings:meta_verifytoken', $p),
        get_string('settings:meta_verifytoken_desc', $p),
        '',
        PARAM_ALPHANUMEXT
    ));

    // Delivery-report callback URLs.
    $token = (string) get_config($p, 'callbacktoken');
    $urls = '';
    foreach (['africastalking_sms', 'africastalking_whatsapp', 'meta_whatsapp'] as $providername) {
        $url = new moodle_url('/message/output/africastalking/callback.php', ['provider' => $providername, 'token' => $token]);
        $urls .= html_writer::tag('dt', get_string('provider:' . $providername, $p))
            . html_writer::tag('dd', html_writer::tag('code', s($url->out(false))));
    }
    $settings->add(new admin_setting_heading(
        "$p/callbacks",
        get_string('settings:callbacks', $p),
        get_string('settings:callbacks_desc', $p) . html_writer::tag('dl', $urls, ['class' => 'mt-2'])
    ));

    // Notification types.
    $settings->add(new admin_setting_heading("$p/types", get_string('settings:types', $p), ''));
    $settings->add(new \message_africastalking\admin\setting_notificationtypes(
        "$p/allowedtypes",
        get_string('settings:allowedtypes', $p),
        get_string('settings:allowedtypes_desc', $p)
    ));

    // Message content.
    $settings->add(new admin_setting_heading("$p/content", get_string('settings:content', $p), ''));
    $segments = [];
    foreach (range(1, 6) as $n) {
        $segments[$n] = get_string('settings:segmentsoption', $p, (object) [
            'n' => $n,
            'gsm' => \message_africastalking\local\text\segmenter::capacity('gsm7', $n),
            'ucs' => \message_africastalking\local\text\segmenter::capacity('ucs2', $n),
        ]);
    }
    $settings->add(new admin_setting_configselect(
        "$p/smsmaxsegments",
        get_string('settings:smsmaxsegments', $p),
        get_string('settings:smsmaxsegments_desc', $p),
        2,
        $segments
    ));
    $settings->add(new admin_setting_configtext(
        "$p/whatsappmaxchars",
        get_string('settings:whatsappmaxchars', $p),
        get_string('settings:whatsappmaxchars_desc', $p),
        1000,
        PARAM_INT
    ));
    $settings->add(new admin_setting_configcheckbox(
        "$p/gsmfriendly",
        get_string('settings:gsmfriendly', $p),
        get_string('settings:gsmfriendly_desc', $p),
        1
    ));
    $settings->add(new admin_setting_configcheckbox(
        "$p/includesitename",
        get_string('settings:includesitename', $p),
        get_string('settings:includesitename_desc', $p),
        1
    ));
    $settings->add(new admin_setting_configcheckbox(
        "$p/includelink_sms",
        get_string('settings:includelink_sms', $p),
        get_string('settings:includelink_sms_desc', $p),
        0
    ));
    $settings->add(new admin_setting_configcheckbox(
        "$p/includelink_whatsapp",
        get_string('settings:includelink_whatsapp', $p),
        get_string('settings:includelink_whatsapp_desc', $p),
        1
    ));

    // Recipients.
    $settings->add(new admin_setting_heading("$p/recipients", get_string('settings:recipients', $p), ''));
    $countries = [];
    foreach (normaliser::COUNTRIES as $iso => [$code]) {
        $countries[$iso] = get_string($iso, 'countries') . ' (+' . $code . ')';
    }
    $settings->add(new admin_setting_configselect(
        "$p/defaultcountry",
        get_string('settings:defaultcountry', $p),
        get_string('settings:defaultcountry_desc', $p),
        'KE',
        $countries
    ));
    $settings->add(new admin_setting_configcheckbox(
        "$p/useprofilephone",
        get_string('settings:useprofilephone', $p),
        get_string('settings:useprofilephone_desc', $p),
        1
    ));
    $settings->add(new admin_setting_configtext(
        "$p/quietstart",
        get_string('settings:quietstart', $p),
        get_string('settings:quietstart_desc', $p),
        '21:00',
        '/^(([01]?\d|2[0-3]):[0-5]\d)?$/',
        6
    ));
    $settings->add(new admin_setting_configtext(
        "$p/quietend",
        get_string('settings:quietend', $p),
        get_string('settings:quietend_desc', $p),
        '06:30',
        '/^(([01]?\d|2[0-3]):[0-5]\d)?$/',
        6
    ));
    $settings->add(new admin_setting_configtext(
        "$p/dailycap",
        get_string('settings:dailycap', $p),
        get_string('settings:dailycap_desc', $p),
        5,
        '/^\d{1,4}$/',
        6
    ));

    // Costs.
    $settings->add(new admin_setting_heading("$p/costs", get_string('settings:costs', $p), ''));
    $settings->add(new admin_setting_configtext(
        "$p/currency",
        get_string('settings:currency', $p),
        get_string('settings:currency_desc', $p),
        'USD',
        '/^[A-Z]{3}$/',
        6
    ));
    $settings->add(new admin_setting_configtextarea(
        "$p/smscosts",
        get_string('settings:smscosts', $p),
        get_string('settings:smscosts_desc', $p),
        config::DEFAULT_SMS_COSTS,
        PARAM_RAW,
        30,
        7
    ));
    $settings->add(new admin_setting_configtext(
        "$p/whatsappcost",
        get_string('settings:whatsappcost', $p),
        get_string('settings:whatsappcost_desc', $p),
        '0.0100',
        '/^\d{1,3}(\.\d{1,4})?$/',
        8
    ));

    // Delivery.
    $settings->add(new admin_setting_heading("$p/delivery", get_string('settings:delivery', $p), ''));
    $settings->add(new admin_setting_configcheckbox(
        "$p/deliverimmediately",
        get_string('settings:deliverimmediately', $p),
        get_string('settings:deliverimmediately_desc', $p),
        1
    ));
    $settings->add(new admin_setting_configtext(
        "$p/maxattempts",
        get_string('settings:maxattempts', $p),
        get_string('settings:maxattempts_desc', $p),
        5,
        '/^([1-9]|10)$/',
        4
    ));
    $settings->add(new admin_setting_configduration(
        "$p/retrybase",
        get_string('settings:retrybase', $p),
        get_string('settings:retrybase_desc', $p),
        60,
        1
    ));
    $settings->add(new admin_setting_configtext(
        "$p/retentiondays",
        get_string('settings:retentiondays', $p),
        get_string('settings:retentiondays_desc', $p),
        180,
        '/^\d{1,4}$/',
        6
    ));
}
