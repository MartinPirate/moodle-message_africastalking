# SMS & WhatsApp notifications for Moodle (`message_africastalking`)

**Requirements:** Moodle 4.5 LTS to 5.0 · PHP 8.2+ · **Maturity:** Beta (0.1.0) · [![Moodle plugin CI](https://github.com/MartinPirate/moodle-message_africastalking/actions/workflows/moodle-ci.yml/badge.svg)](https://github.com/MartinPirate/moodle-message_africastalking/actions/workflows/moodle-ci.yml)

**Status (beta):** simulator mode (the default) needs no account and runs the real request builders and
parsers. Live sending needs your own Africa's Talking and/or Meta WhatsApp Cloud API account
(paid per message); the live providers are built from the providers' API documentation and are not yet
proven against production accounts.

A Moodle message output that sends any Moodle notification to a student's phone by **SMS** (Africa's
Talking) and/or **WhatsApp** (Meta WhatsApp Cloud API or Africa's Talking WhatsApp). Assignment
due, grade released, forum post, course announcement, a message from the tutor: if Moodle can
notify about it, this plugin can text it.

It adds an **SMS & WhatsApp** column to every user's notification preferences. Students enter a
mobile number, opt into SMS, WhatsApp or both, and set quiet hours. Admins choose which
notification types may go to phones, cap messages per user per day, and see every message, its
delivery status, SMS part count and estimated cost in an **Outbox**.

![Outbox with delivered, failed, retrying and capped messages](docs/screenshots/04-outbox.png)

## Why

In much of Africa, many students study online on prepaid mobile data, on shared or low-end
phones, and on patchy connections. They do not check email, and they do not open the LMS every
day. They miss the deadline reminder, the grade, the exam timetable. An SMS reaches every phone,
including a feature phone with no data, and it is read within minutes. WhatsApp is where students
already are when they do have data, and a message can carry the link back to Moodle.

This plugin connects Moodle's notification system to those channels. Moodle components do not
need to change, and the cost stays under control: opt-in, a per-type allow-list, a daily cap,
SMS length limits and cost estimates before anything is sent.

## Features

| Area | What it does |
|---|---|
| Channels | SMS through Africa's Talking (sandbox or production, username + API key, sender ID / shortcode). WhatsApp through the Meta WhatsApp Cloud API or Africa's Talking WhatsApp. Each channel can be switched off. |
| Pluggable providers | All HTTP sits behind interfaces: a `provider` builds requests and parses answers and callbacks, a `transport` decides whether the request really leaves the server, an `http\client` is the only code that touches the network. To add a provider, write one class and register it in `provider\registry`. |
| Simulator mode (default) | A "log only" transport. It records every message in the Outbox and runs a faked provider answer through the provider's **real** parser, then plays the delivery-report callback through the **real** callback parser. No credentials are needed and nothing leaves the server. |
| Phone numbers | Users enter their own number, with a fallback to the profile "Mobile phone" (then "Phone") field. Numbers are normalised to E.164 for Kenya, Nigeria, Uganda, Tanzania, Rwanda, South Africa and Ghana: `0712 345 678`, `+254 712-345-678`, `00254…`, `254…`, `712345678` and `+254 0712…` all become `+254712345678`. Only mobile ranges are accepted. Numbers are masked in the Outbox unless an admin asks to see them. |
| Opt-in | SMS and WhatsApp are opted into separately, and both are off until the user switches them on. The `message/africastalking:receive` capability can switch a role off entirely. |
| Quiet hours | Per user, in the user's own timezone (site default 21:00 to 06:30). A window can wrap midnight and is DST-safe. Messages that arrive during quiet hours are held (status "Quiet hours") and sent when the window ends. A retry that comes due at night is held again. |
| Notification types | Admin multi-select of every message provider on the site. The default is assignment notifications, due soon, overdue, forum posts, grade notifications and personal messages. Users still choose per type in their preferences. |
| SMS length | Exact GSM-7 vs UCS-2 detection. The GSM-7 extension characters (`€ [ ] { } ~ ^ \|`) count as 2 septets, emoji count as 2 UTF-16 units. Concatenation counts 160/153 (GSM-7) and 70/67 (UCS-2) and never splits an escape pair or a surrogate pair across parts. |
| Smart truncation | A maximum of 1 to 6 parts (the setting shows "2 part(s): 306 GSM-7 / 134 Unicode characters"). The text is cut at a word boundary with an ellipsis that keeps the encoding (`...` in GSM-7, `…` in UCS-2). Optionally, curly quotes, dashes and `…` are replaced with GSM-7 equivalents, so one stray `’` does not switch a whole SMS to 70-character UCS-2 parts. WhatsApp has its own character limit. |
| Cost | Price per SMS part by country (KE=0.0065 ...) and per WhatsApp message, in a currency you choose. The estimate is stored for every message, next to the cost the provider reports (for example `KES 0.8000`). The Outbox shows 30-day totals. |
| Daily cap | At most N messages per user per local day. Extra notifications are recorded as "Capped" (cost 0) and still appear in Moodle. |
| Delivery reports | `callback.php?provider=…&token=…`. The secret token is compared in constant time. Meta's `X-Hub-Signature-256` is checked when an app secret is set. The Meta GET verification handshake is supported. The body size is capped. A monotonic guard means a late "Sent" never overwrites "Delivered" and reports cannot touch another provider's messages. |
| Retries | Transient errors (network, 5xx, rate limits, AT 405/500/501, Meta 130429...) go to "Retrying" with exponential backoff: base × 2^(n−1), capped at 6 h, up to N attempts, then "Failed". The scheduled task `process_queue` runs every minute. Rows stuck in "sending" after a crash are recovered. Permanent errors (invalid number, blacklisted, outside the WhatsApp 24 h window) fail at once. |
| Outbox | An admin page with 30-day cards (messages, delivered %, failed / pending / capped, SMS parts, estimated spend), status and channel filters, the message bubble with encoding, character count, part count and error, and buttons for retry now, process queue and simulate delivery reports. |
| Privacy | Full privacy provider: the outbox table, the five user preferences, and Africa's Talking and Meta declared as external locations. Export and delete per user, per user list and per context. A daily task purges Outbox rows after the retention period (default 180 days). |
| Capabilities | `message/africastalking:receive` (user), `:viewoutbox` and `:managequeue` (manager, RISK_PERSONAL). |

## Install

**From the Moodle plugins directory** (after approval): download the ZIP from
<https://moodle.org/plugins/message_africastalking>, or install it from *Site administration > Plugins > Install plugins*.

**From a ZIP**: download the latest release ZIP from
<https://github.com/MartinPirate/moodle-message_africastalking/releases> and upload it under
*Site administration > Plugins > Install plugins*. The ZIP holds a single `africastalking/` folder.

**From Git**:

```bash
cd /path/to/moodle
git clone https://github.com/MartinPirate/moodle-message_africastalking.git message/output/africastalking
php admin/cli/upgrade.php --non-interactive
```

Either way, finish the install at *Site administration > Notifications* (or with the CLI upgrade above).

## Configuration

1. *Site administration > Messaging > Notification settings*: check that **SMS & WhatsApp** is enabled.
2. *Site administration > Messaging > SMS & WhatsApp*: keep **Simulator** mode while you try it.
   Choose the channels, the notification types, the SMS length, quiet hours, the daily cap and prices.
3. Students: *Preferences > Notification preferences > SMS & WhatsApp* (cog icon). Enter a mobile
   number, switch SMS and/or WhatsApp on, and set quiet hours.
4. *Site administration > Messaging > SMS & WhatsApp Outbox*: watch the messages.

## Providers

| Provider | Channel | Request | Delivery report |
|---|---|---|---|
| `africastalking_sms` | SMS | `POST https://api[.sandbox].africastalking.com/version1/messaging`, form `username,to,message,from`, header `apiKey` | Form POST `id,status,failureReason,…`: `Success` → delivered, `Failed`/`Rejected` → failed, `Sent`/`Submitted`/`Buffered` → sent |
| `meta_whatsapp` | WhatsApp | `POST https://graph.facebook.com/{version}/{phone-number-id}/messages`, Bearer token, text message | Webhook `entry[].changes[].value.statuses[]`: `delivered`/`read` → delivered, `failed` → failed. Signature checked. |
| `africastalking_whatsapp` | WhatsApp | `POST` to a configurable endpoint (default `https://chat.africastalking.com/whatsapp/message/send`), JSON `username,waNumber,phoneNumber,body.message` | JSON `messageId,status` |

Going live:

1. **Africa's Talking SMS.** Create an app, then set the username and API key. Register a sender ID
   or shortcode (needed for production in most countries). Set *Environment* to production. Paste
   the SMS callback URL from the settings page into *SMS > Delivery Reports* in the AT dashboard.
2. **Meta WhatsApp Cloud API.** Set the phone number ID, a permanent system-user token, the app
   secret and a verify token. Subscribe the webhook to `messages` with the Meta callback URL.
   Note: outside the 24-hour customer-service window Meta only delivers approved **template**
   messages (error 131047). This plugin sends free-form text, which is fine for testing and for
   users who recently messaged the business number. Template support is listed under "Not done yet".
3. **Africa's Talking WhatsApp.** The request shape follows AT's chat API. Check the endpoint
   and body against your account's documentation before you go live; the endpoint is a setting.
4. Switch *Mode* to **Live**. The processor reports "not configured" if the active provider has no
   credentials, so nothing is sent half-configured.

Credentials live in Moodle's config table (password-unmask fields). They are never logged.
Rejected callbacks are logged without the token.

## Simulator mode

Simulator mode is the default and needs no account. Outcomes depend on the last digits of the number, so a demo is repeatable:

| Number ends in | Simulated outcome |
|---|---|
| `000` | Rejected by the provider (`403 InvalidPhoneNumber` / Meta `131026`) → **Failed** |
| `88` | Network timeout / 429 every time → **Retrying** with backoff, then **Failed** after the max attempts |
| `9` | Accepted; the delivery report says failed (`AbsentSubscriber`) → **Failed** |
| anything else | Accepted; delivery report `Success` → **Delivered** |

Simulated delivery reports are played by the queue task, or by **Simulate delivery reports** on the Outbox page.

### Demo data

```bash
php message/output/africastalking/cli/seed_demo.php --course=BUS101
```

The script gives eight BUS101 students phone numbers in KE, UG, TZ, NG, RW and ZA, with different opt-ins.
One student uses the profile-mobile fallback and one has quiet hours covering "now". Then it fires
**real** Moodle notifications through the normal messaging stack:

- a course announcement in the Announcements forum (`mod_forum` cron + adhoc tasks);
- released grades on "Business plan draft" (`assign::cron()`);
- "due soon" reminders for "Marketing mix reflection";
- direct messages from teacher1, including a long Swahili message with an emoji (UCS-2, 2 parts, shortened).

It ends by running the queue task, which produces about 27 Outbox rows: delivered, failed (rejected / absent
subscriber / WhatsApp undeliverable), retrying, quiet hours and capped. Re-running it resets the demo.
It refuses to run in live mode.

## Screenshots

| | |
|---|---|
| ![Preferences](docs/screenshots/01-notification-preferences.png) The **SMS & WhatsApp** column in a student's notification preferences | ![Phone and opt-in](docs/screenshots/02-phone-and-opt-in.png) Mobile number, SMS / WhatsApp opt-in, quiet hours, daily-cap notice |
| ![Provider settings](docs/screenshots/03-admin-provider-settings.png) Admin: mode, channels, WhatsApp provider, Africa's Talking credentials | ![Limits and costs](docs/screenshots/05-admin-limits-and-costs.png) Admin: SMS length (parts), GSM-7, recipients, quiet hours, daily cap, prices |
| ![Outbox](docs/screenshots/04-outbox.png) Outbox: delivered / failed / retrying / capped, parts, encoding, cost | |

## Tests

```bash
php admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite message_africastalking_testsuite
```

There are 87 tests and about 320 assertions. No test calls a real endpoint: the transport is replaced in
Moodle's DI container with a recording fake, or the simulator transport is used, and the clock is frozen
with `mock_clock_with_frozen()`.

| Test file | Covers |
|---|---|
| `tests/local/normaliser_test.php` | E.164 for 7 countries, every input shape, landlines, wrong lengths, unsupported countries, injection |
| `tests/local/segmenter_test.php` | GSM-7 vs UCS-2 detection, the 160/161, 306/307, 70/71, 134/135 boundaries, extension chars, emoji, no split escape pairs or surrogates |
| `tests/local/truncator_test.php` | Fits unchanged, word boundary, multi-part, UCS-2 ellipsis, emoji safety, hard cut, WhatsApp limit, GSM-friendly punctuation |
| `tests/local/quiet_hours_test.php` | Overnight and daytime windows, recipient timezone, disabled/invalid, DST night |
| `tests/local/daily_cap_test.php` | Cap reached, capped rows cost 0 and do not count, reset at local midnight, per user, unlimited |
| `tests/message_output_africastalking_test.php` | `send_message` via the fake transport (both channels, composition, GSM-7, cost), truncation and parts, every skip rule, profile fallback, quiet-hours deferral, rejected vs transient, `message_send()` end to end, preferences form, system configuration |
| `tests/local/callback_controller_test.php` | AT delivered/failed, monotonic guard, unknown ids, bad token 403, cross-provider isolation, Meta signature + `read` + GET handshake, payload limit |
| `tests/task/process_queue_test.php` | Backoff maths, retry → retry → failed at max attempts, a retry in quiet hours is held, queued rows, stale "sending" recovery, simulator end to end |
| `tests/local/providers_test.php` | Request building and response/callback parsing for all three providers, simulator wire formats through the real parsers |
| `tests/privacy/provider_test.php` | Metadata, contexts, users, export of data and preferences, delete for user / user list / context |

## Not done yet

- WhatsApp **template** messages (needed for Meta business-initiated messages outside the 24 h window).
- WhatsApp-first with SMS fallback when the WhatsApp message fails.
- Per-country price import from the provider's rate card (prices are typed in by hand).
- Behat tests for the preferences modal and the Outbox page.

## Privacy

The plugin stores each outgoing message in its Outbox (`message_africastalking_out`: recipient user
id, phone number, channel, text, status, estimated cost, timestamps) and five user preferences (mobile
number, SMS opt-in, WhatsApp opt-in, quiet hours start and end). In live mode the phone number and
message text are sent to Africa's Talking and/or Meta, both declared as external locations; in simulator
mode nothing leaves the server. Outbox rows are purged after the retention period (default 180 days).
The Privacy API provider exports and deletes all of it per user, per user list and per context.

## Issues and support

Report bugs and feature requests at <https://github.com/MartinPirate/moodle-message_africastalking/issues>.

## Licence

GNU GPL v3 or later. See [LICENSE](LICENSE).
