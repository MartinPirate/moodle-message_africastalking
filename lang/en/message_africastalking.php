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
 * English strings for message_africastalking.
 *
 * @package    message_africastalking
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['africastalking:managequeue'] = 'Retry queued SMS/WhatsApp messages and run the simulator';
$string['africastalking:receive'] = 'Receive notifications by SMS and WhatsApp';
$string['africastalking:viewoutbox'] = 'View the SMS & WhatsApp Outbox';
$string['allchannels'] = 'All channels';
$string['attempts'] = '{$a} attempts';
$string['channel:sms'] = 'SMS';
$string['channel:whatsapp'] = 'WhatsApp';
$string['chars'] = '{$a} chars';
$string['col:channel'] = 'Channel';
$string['col:cost'] = 'Est. cost';
$string['col:message'] = 'Message';
$string['col:notification'] = 'Notification';
$string['col:recipient'] = 'Phone';
$string['col:segments'] = 'Parts';
$string['col:time'] = 'Created';
$string['encoding:gsm7'] = 'GSM-7';
$string['encoding:ucs2'] = 'UCS-2 (Unicode)';
$string['encoding:utf8'] = 'Text';
$string['error:dailycap'] = 'Daily limit of {$a} messages reached for this user';
$string['error:invalidphone'] = '"{$a}" is not a valid mobile number. Use the international format, for example +254 712 345 678.';
$string['error:invalidquiethours'] = 'Choose a valid start and end time for quiet hours.';
$string['error:providernotconfigured'] = 'Provider {$a} has no credentials (live mode)';
$string['error:retriesexhausted'] = 'Gave up after the maximum number of attempts. Last error: {$a}';
$string['form:cap'] = 'To control costs, you receive at most {$a} text messages per day. Everything is still in your Moodle notifications.';
$string['form:channels'] = 'Send my notifications by';
$string['form:from'] = 'From';
$string['form:phone'] = 'Mobile number';
$string['form:phone_help'] = 'Supported: {$a}. A local number such as 0712 345 678 is fine.';
$string['form:profilephone'] = 'Using the mobile number from your profile: {$a}. Enter another number to override it.';
$string['form:quiethours'] = 'Quiet hours';
$string['form:quiethours_help'] = 'Messages that arrive during quiet hours are held and sent when they end (your timezone).';
$string['form:quieton'] = 'Do not text me at night';
$string['form:sms'] = 'SMS';
$string['form:sms_help'] = 'Works on every phone, no data needed. Long messages are shortened to {$a} SMS parts.';
$string['form:to'] = 'to';
$string['form:until'] = 'Until';
$string['form:whatsapp'] = 'WhatsApp';
$string['form:whatsapp_help'] = 'Needs WhatsApp on this number. Includes a link back to Moodle.';
$string['masknumbers'] = 'Mask numbers';
$string['nextattempt'] = 'Next: {$a}';
$string['outbox'] = 'SMS & WhatsApp Outbox';
$string['pluginname'] = 'SMS & WhatsApp';
$string['privacy:metadata:external:africastalking'] = 'Africa\'s Talking delivers SMS (and optionally WhatsApp) messages. The phone number and the message text are sent to it.';
$string['privacy:metadata:external:message'] = 'The notification text';
$string['privacy:metadata:external:metawhatsapp'] = 'The Meta WhatsApp Cloud API delivers WhatsApp messages. The phone number and the message text are sent to it.';
$string['privacy:metadata:external:phone'] = 'The recipient\'s mobile number';
$string['privacy:metadata:outbox'] = 'A log of SMS and WhatsApp messages sent to a user, with their delivery state.';
$string['privacy:metadata:outbox:body'] = 'The message text';
$string['privacy:metadata:outbox:channel'] = 'SMS or WhatsApp';
$string['privacy:metadata:outbox:costestimate'] = 'The estimated cost of the message';
$string['privacy:metadata:outbox:recipient'] = 'The phone number the message was sent to';
$string['privacy:metadata:outbox:status'] = 'The delivery state';
$string['privacy:metadata:outbox:timecreated'] = 'When the message was created';
$string['privacy:metadata:outbox:userid'] = 'The user the message was sent to';
$string['privacy:metadata:preference:phone'] = 'Mobile number for SMS and WhatsApp notifications';
$string['privacy:metadata:preference:quietend'] = 'End of the user\'s quiet hours';
$string['privacy:metadata:preference:quietstart'] = 'Start of the user\'s quiet hours';
$string['privacy:metadata:preference:sms'] = 'Whether the user opted into SMS notifications';
$string['privacy:metadata:preference:whatsapp'] = 'Whether the user opted into WhatsApp notifications';
$string['processqueue'] = 'Process queue now';
$string['provider:africastalking_sms'] = 'Africa\'s Talking SMS';
$string['provider:africastalking_whatsapp'] = 'Africa\'s Talking WhatsApp';
$string['provider:meta_whatsapp'] = 'Meta WhatsApp Cloud API';
$string['providercost'] = 'Provider: {$a}';
$string['queueprocessed'] = 'Queue processed.';
$string['reportssimulated'] = '{$a} delivery report(s) simulated.';
$string['retrynow'] = 'Retry now';
$string['retryqueued'] = 'The message will be retried on the next queue run.';
$string['segmentscount'] = '{$a} SMS part(s) billed';
$string['settings:allowedtypes'] = 'Notifications sent to phones';
$string['settings:allowedtypes_desc'] = 'Only these notification types can go out by SMS or WhatsApp. Keep it to what matters: deadlines, grades, announcements. Users still choose per type on their notification preferences page.';
$string['settings:at'] = 'Africa\'s Talking';
$string['settings:at_apikey'] = 'API key';
$string['settings:at_apikey_desc'] = 'From the Africa\'s Talking dashboard (Settings > API Key). Stored in the Moodle config table; never logged.';
$string['settings:at_desc'] = 'Used for SMS, and for WhatsApp when "Africa\'s Talking WhatsApp" is the WhatsApp provider.';
$string['settings:at_environment'] = 'Environment';
$string['settings:at_environment_desc'] = 'Sandbox messages go to the Africa\'s Talking simulator app, not to real phones.';
$string['settings:at_production'] = 'Production (api.africastalking.com)';
$string['settings:at_sandbox'] = 'Sandbox (api.sandbox.africastalking.com)';
$string['settings:at_senderid'] = 'Sender ID / shortcode';
$string['settings:at_senderid_desc'] = 'Registered alphanumeric sender ID (up to 11 characters) or shortcode. Leave empty to use the Africa\'s Talking default.';
$string['settings:at_username'] = 'Username';
$string['settings:at_username_desc'] = 'Your Africa\'s Talking app username. Use "sandbox" for the sandbox.';
$string['settings:at_wanumber'] = 'WhatsApp business number';
$string['settings:at_wanumber_desc'] = 'The WhatsApp number registered with Africa\'s Talking, in E.164 format.';
$string['settings:at_whatsappurl'] = 'WhatsApp endpoint';
$string['settings:at_whatsappurl_desc'] = 'Africa\'s Talking WhatsApp send endpoint. Check it against your account documentation before going live.';
$string['settings:callbacks'] = 'Delivery reports';
$string['settings:callbacks_desc'] = 'Paste these URLs into each provider\'s delivery-report (callback / webhook) setting. The token in the URL authenticates the provider; keep it secret. For Meta, set the same verify token here and in the webhook configuration, and the app secret so signatures are checked.';
$string['settings:channel_sms'] = 'Allow SMS';
$string['settings:channel_sms_desc'] = 'Reaches every phone, including feature phones without data.';
$string['settings:channel_whatsapp'] = 'Allow WhatsApp';
$string['settings:channel_whatsapp_desc'] = 'Cheaper for long messages and can include links. Needs data on the student\'s phone.';
$string['settings:content'] = 'Message content';
$string['settings:costs'] = 'Cost estimates';
$string['settings:currency'] = 'Currency';
$string['settings:currency_desc'] = 'ISO 4217 code used for estimates, for example USD or KES.';
$string['settings:dailycap'] = 'Daily limit per user';
$string['settings:dailycap_desc'] = 'Most SMS/WhatsApp messages one user gets per day (their timezone). Extra notifications are recorded as "capped" and still appear in Moodle. 0 = no limit.';
$string['settings:defaultcountry'] = 'Default country';
$string['settings:defaultcountry_desc'] = 'Country used for numbers typed without a country code (for example 0712 345 678).';
$string['settings:deliverimmediately'] = 'Send immediately';
$string['settings:deliverimmediately_desc'] = 'Send as soon as the notification fires. When off, the "Send queued SMS & WhatsApp messages" task sends them (every minute).';
$string['settings:delivery'] = 'Delivery and retries';
$string['settings:general'] = 'General';
$string['settings:gsmfriendly'] = 'Keep SMS in GSM-7';
$string['settings:gsmfriendly_desc'] = 'Replace curly quotes, dashes and ellipses with plain equivalents. One curly quote switches a whole SMS to UCS-2, which holds 70 characters instead of 160.';
$string['settings:includelink_sms'] = 'Add link to SMS';
$string['settings:includelink_sms_desc'] = 'Append the notification link to SMS messages (uses about 60 characters).';
$string['settings:includelink_whatsapp'] = 'Add link to WhatsApp';
$string['settings:includelink_whatsapp_desc'] = 'Append the notification link to WhatsApp messages.';
$string['settings:includesitename'] = 'Prefix with site name';
$string['settings:includesitename_desc'] = 'Start every message with the site short name so students know who is texting.';
$string['settings:intro'] = 'Send Moodle notifications to students\' phones by SMS and WhatsApp. Students add their number and opt in on their notification preferences page. Every message is recorded in the <a href="{$a}">Outbox</a>.';
$string['settings:maxattempts'] = 'Maximum attempts';
$string['settings:maxattempts_desc'] = 'Attempts before a message that keeps hitting temporary errors is marked failed (1 to 10).';
$string['settings:meta'] = 'Meta WhatsApp Cloud API';
$string['settings:meta_accesstoken'] = 'Access token';
$string['settings:meta_accesstoken_desc'] = 'A permanent system-user token with the whatsapp_business_messaging permission.';
$string['settings:meta_apiversion'] = 'Graph API version';
$string['settings:meta_apiversion_desc'] = 'For example v21.0.';
$string['settings:meta_appsecret'] = 'App secret';
$string['settings:meta_appsecret_desc'] = 'Used to check the X-Hub-Signature-256 signature of status webhooks.';
$string['settings:meta_desc'] = 'Outside the 24-hour customer-service window Meta delivers only approved template messages. Use a template for business-initiated notifications in production.';
$string['settings:meta_phonenumberid'] = 'Phone number ID';
$string['settings:meta_phonenumberid_desc'] = 'The WhatsApp Business phone number ID (not the phone number).';
$string['settings:meta_verifytoken'] = 'Webhook verify token';
$string['settings:meta_verifytoken_desc'] = 'Any random string; enter the same value in the Meta webhook configuration.';
$string['settings:mode'] = 'Mode';
$string['settings:mode_desc'] = 'Simulator records every message in the Outbox and fakes provider answers and delivery reports. Nothing leaves the server. Switch to live only after entering credentials.';
$string['settings:mode_live'] = 'Live: send through the providers';
$string['settings:mode_simulator'] = 'Simulator: log only, never send';
$string['settings:quietend'] = 'Default quiet hours end';
$string['settings:quietend_desc'] = 'HH:MM, in each user\'s timezone.';
$string['settings:quietstart'] = 'Default quiet hours start';
$string['settings:quietstart_desc'] = 'HH:MM, in each user\'s timezone. Users can change or turn off their quiet hours. Leave both empty for none.';
$string['settings:recipients'] = 'Recipients';
$string['settings:retentiondays'] = 'Keep Outbox for (days)';
$string['settings:retentiondays_desc'] = 'Older messages are deleted by a daily task. Phone numbers are personal data.';
$string['settings:retrybase'] = 'First retry after';
$string['settings:retrybase_desc'] = 'Wait before the first retry; it doubles after every failed attempt (up to 6 hours).';
$string['settings:segmentsoption'] = '{$a->n} part(s): {$a->gsm} GSM-7 / {$a->ucs} Unicode characters';
$string['settings:smscosts'] = 'SMS price per part';
$string['settings:smscosts_desc'] = 'One line per country: ISO code = price per SMS part. The defaults are placeholders: copy the rates from your Africa\'s Talking rate card.';
$string['settings:smsmaxsegments'] = 'Maximum SMS length';
$string['settings:smsmaxsegments_desc'] = 'Longer messages are shortened at a word boundary with an ellipsis. Every part is billed as one SMS.';
$string['settings:types'] = 'Notification types';
$string['settings:useprofilephone'] = 'Fall back to profile phone';
$string['settings:useprofilephone_desc'] = 'If a user has not entered a number, use the mobile phone (then phone) field of their profile.';
$string['settings:whatsappcost'] = 'WhatsApp price per message';
$string['settings:whatsappcost_desc'] = 'Estimate per message, in the currency above.';
$string['settings:whatsappmaxchars'] = 'Maximum WhatsApp length';
$string['settings:whatsappmaxchars_desc'] = 'Characters (WhatsApp allows up to 4096).';
$string['settings:whatsappprovider'] = 'WhatsApp provider';
$string['settings:whatsappprovider_desc'] = 'Which API sends WhatsApp messages.';
$string['shownumbers'] = 'Show full numbers';
$string['simulatereports'] = 'Simulate delivery reports';
$string['simulated'] = 'simulated';
$string['simulatorbanner'] = '<strong>Simulator mode.</strong> Messages are recorded here and never leave the server. Provider answers and delivery reports are simulated.';
$string['stat:cost'] = 'Estimated spend';
$string['stat:cost_help'] = 'Excludes capped messages';
$string['stat:last30'] = 'Last 30 days';
$string['stat:messages'] = 'Messages';
$string['stat:pendingcapped'] = '{$a->pending} pending · {$a->capped} capped';
$string['stat:segments'] = 'SMS parts';
$string['stat:segments_help'] = 'Billed units, after concatenation';
$string['status:capped'] = 'Capped';
$string['status:deferred'] = 'Quiet hours';
$string['status:delivered'] = 'Delivered';
$string['status:failed'] = 'Failed';
$string['status:queued'] = 'Queued';
$string['status:retry'] = 'Retrying';
$string['status:sending'] = 'Sending';
$string['status:sent'] = 'Sent';
$string['task:processqueue'] = 'Send queued SMS & WhatsApp messages';
$string['task:purgeoutbox'] = 'Delete old SMS & WhatsApp Outbox entries';
$string['truncated'] = 'shortened';
