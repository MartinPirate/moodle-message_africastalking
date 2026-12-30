# SMS & WhatsApp notifications for Moodle (`message_africastalking`)

![CI](https://github.com/MartinPirate/moodle-message_africastalking/actions/workflows/moodle-ci.yml/badge.svg)

**Requirements:** Moodle 4.5 LTS to 5.0 · PHP 8.2+ · **Maturity:** Beta (0.1.1)

**Status (beta):** simulator mode (the default) needs no account and runs the real request builders and
parsers. Live sending needs your own Africa's Talking and/or Meta WhatsApp Cloud API account
(paid per message); the live providers are built from the providers' API documentation and are not yet
proven against production accounts. WhatsApp template messages are not supported yet (see
[Not done yet](#not-done-yet)).

![Outbox with delivered, failed, retrying and capped messages](docs/screenshots/04-outbox.png)

*The admin Outbox in simulator mode: 30-day totals, filters, and every message with its channel,
masked number, text, encoding, SMS parts, estimated and reported cost, and delivery status.*

A Moodle message output that sends any Moodle notification to a student's phone by **SMS** (Africa's
Talking) and/or **WhatsApp** (Meta WhatsApp Cloud API or Africa's Talking WhatsApp). Assignment
due, grade released, forum post, course announcement, a message from the tutor: if Moodle can
notify about it, this plugin can text it.

It adds an **SMS & WhatsApp** column to every user's notification preferences. Students enter a
mobile number, opt into SMS, WhatsApp or both, and set quiet hours. Admins choose which
notification types may go to phones, cap messages per user per day, and see every message, its
delivery status, SMS part count and estimated cost in an **Outbox**.

## Contents

- [Why](#why)
- [Features](#features)
- [How it works](#how-it-works)
- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [Simulator mode and demo data](#simulator-mode-and-demo-data)
- [Usage by role](#usage-by-role)
- [Privacy and data](#privacy-and-data)
- [Security notes](#security-notes)
- [Testing](#testing)
- [Status and roadmap](#status-and-roadmap)
- [Contributing and issues](#contributing-and-issues)
- [Licence](#licence)
- [Author](#author)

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

### An SMS & WhatsApp column in notification preferences

![The SMS & WhatsApp column in a student's notification preferences](docs/screenshots/01-notification-preferences.png)

*A student's Notification preferences page with the new **SMS & WhatsApp** column next to Web and Email.*

The plugin is a standard Moodle message output (processor), so it appears in every user's
notification preferences. Users switch it on or off per notification type, exactly as they do for
email. Only the types the admin allows (see [Notification types](#notification-types)) are ever
sent to a phone.

### Mobile number, opt-in and quiet hours per user

![Mobile number, SMS and WhatsApp opt-in, quiet hours and daily-limit notice](docs/screenshots/02-phone-and-opt-in.png)

*The cog next to **SMS & WhatsApp** opens the user's settings: mobile number, SMS / WhatsApp
opt-in, quiet hours, and a notice showing the daily limit.*

- **Phone numbers.** Users enter their own number, with a fallback to the profile "Mobile phone"
  (then "Phone") field. Numbers are normalised to E.164 for Kenya, Nigeria, Uganda, Tanzania,
  Rwanda, South Africa and Ghana: `0712 345 678`, `+254 712-345-678`, `00254…`, `254…`,
  `712345678` and `+254 0712…` all become `+254712345678`. Only mobile ranges are accepted; an
  invalid number is refused when the form is saved.
- **Opt-in.** SMS and WhatsApp are opted into separately, and both are off until the user
  switches them on. The `message/africastalking:receive` capability can switch a role off entirely.
- **Quiet hours.** Per user, in the user's own timezone (site default 21:00 to 06:30). A window can
  wrap midnight and is DST-safe. Messages that arrive during quiet hours are held (status
  "Quiet hours") and sent when the window ends. A retry that comes due at night is held again.
  Users can change their window or turn quiet hours off.

### Channels and pluggable providers

![Admin settings: mode, channels, WhatsApp provider and Africa's Talking credentials](docs/screenshots/03-admin-provider-settings.png)

*Admin settings, top half: simulator/live mode, the two channels, the WhatsApp provider and the
Africa's Talking credentials.*

- **Channels.** SMS through Africa's Talking (sandbox or production, username + API key, sender ID /
  shortcode). WhatsApp through the Meta WhatsApp Cloud API or Africa's Talking WhatsApp. Each
  channel can be switched off.
- **Pluggable providers.** All HTTP sits behind interfaces: a `provider` builds requests and parses
  answers and callbacks, a `transport` decides whether the request really leaves the server, and
  an `http\client` is the only code that touches the network. To add a provider, write one class and
  register it in `provider\registry`.

| Provider | Channel | Request | Delivery report |
|---|---|---|---|
| `africastalking_sms` | SMS | `POST https://api[.sandbox].africastalking.com/version1/messaging`, form `username,to,message,from`, header `apiKey` | Form POST `id,status,failureReason,…`: `Success` → delivered, `Failed`/`Rejected` → failed, `Sent`/`Submitted`/`Buffered` → sent |
| `meta_whatsapp` | WhatsApp | `POST https://graph.facebook.com/{version}/{phone-number-id}/messages`, Bearer token, text message | Webhook `entry[].changes[].value.statuses[]`: `delivered`/`read` → delivered, `failed` → failed. Signature checked. |
| `africastalking_whatsapp` | WhatsApp | `POST` to a configurable endpoint (default `https://chat.africastalking.com/whatsapp/message/send`), JSON `username,waNumber,phoneNumber,body.message` | JSON `messageId,status` |

### SMS length, smart truncation, daily cap and cost

![Admin settings: SMS length, GSM-7, recipients, quiet hours, daily cap and prices](docs/screenshots/05-admin-limits-and-costs.png)

*Admin settings, lower half: maximum SMS length in parts, GSM-7 handling, message content options,
recipients, default quiet hours, the daily cap and SMS prices per country.*

- **SMS length.** Exact GSM-7 vs UCS-2 detection. The GSM-7 extension characters
  (`€ [ ] { } ~ ^ \|`) count as 2 septets, emoji count as 2 UTF-16 units. Concatenation counts
  160/153 (GSM-7) and 70/67 (UCS-2) and never splits an escape pair or a surrogate pair across parts.
- **Smart truncation.** A maximum of 1 to 6 parts (the setting shows "2 part(s): 306 GSM-7 / 134
  Unicode characters"). The text is cut at a word boundary with an ellipsis that keeps the encoding
  (`...` in GSM-7, `…` in UCS-2). Optionally, curly quotes, dashes and `…` are replaced with GSM-7
  equivalents, so one stray `’` does not switch a whole SMS to 70-character UCS-2 parts. WhatsApp
  has its own character limit.
- **Message text.** A component's dedicated SMS text (`fullmessagesms`) is used for SMS when present,
  otherwise the short message, the subject, then the full message, converted to plain text. Each
  message can start with the site short name, and the notification link can be added (on by default
  for WhatsApp, off for SMS).
- **Daily cap.** At most N messages per user per local day. Extra notifications are recorded as
  "Capped" (cost 0) and still appear in Moodle.
- **Cost.** Price per SMS part by country (KE=0.0065 ...) and per WhatsApp message, in a currency you
  choose. The estimate is stored for every message, next to the cost the provider reports (for
  example `KES 0.8000`). The Outbox shows 30-day totals.

### Outbox, delivery reports and retries

The hero screenshot above is the Outbox.

- **Outbox.** An admin page with 30-day cards (messages, delivered %, failed / pending / capped, SMS
  parts, estimated spend), status and channel filters, the message bubble with encoding, character
  count, part count and error, and buttons for retry now, process queue and simulate delivery
  reports. Phone numbers are masked (`+254••••••678`) unless the viewer clicks **Show full numbers**.
- **Delivery reports.** `callback.php?provider=…&token=…` updates each message to Sent, Delivered or
  Failed. A monotonic guard means a late "Sent" never overwrites "Delivered", and reports cannot touch
  another provider's messages. See [Security notes](#security-notes).
- **Retries.** Transient errors (network, 5xx, rate limits, AT 405/500/501, Meta 130429...) go to
  "Retrying" with exponential backoff: base × 2^(n−1), capped at 6 h, up to N attempts, then "Failed".
  The scheduled task `process_queue` runs every minute. Rows stuck in "sending" for 15 minutes after
  a crash are recovered. Permanent errors (invalid number, blacklisted, outside the WhatsApp 24 h
  window) fail at once.

### Simulator mode (default)

A "log only" transport. It records every message in the Outbox and runs a faked provider answer
through the provider's **real** parser, then plays the delivery-report callback through the **real**
callback parser. No credentials are needed and nothing leaves the server. See
[Simulator mode and demo data](#simulator-mode-and-demo-data).

### Privacy and capabilities

- **Privacy.** Full privacy provider: the outbox table, the five user preferences, and Africa's
  Talking and Meta declared as external locations. Export and delete per user, per user list and per
  context. A daily task purges Outbox rows after the retention period (default 180 days).
- **Capabilities.** `message/africastalking:receive` (user), `:viewoutbox` and `:managequeue`
  (manager, RISK_PERSONAL).

## How it works

```mermaid
flowchart TD
    A["Moodle notification<br/>(assignment, grade, forum, message...)"] --> B["message_output_africastalking::send_message()"]
    B --> C{"User active and has<br/>message/africastalking:receive?"}
    C -- no --> X["Skipped (Moodle still shows it)"]
    C -- yes --> D{"Phone number, type on the<br/>allow-list, channel enabled<br/>and user opted in?"}
    D -- no --> X
    D -- yes --> E["Compose text, then truncate<br/>(SMS parts / WhatsApp chars)<br/>and estimate cost"]
    E --> F{"Daily cap reached?"}
    F -- yes --> G["Outbox row: Capped (cost 0)"]
    F -- no --> H{"Quiet hours now?"}
    H -- yes --> I["Outbox row: Quiet hours<br/>(next attempt = end of window)"]
    H -- no --> J{"Send immediately?"}
    J -- no --> K["Outbox row: Queued"]
    J -- yes --> L["Outbox row: Sending"]
    L --> M{"Transport"}
    M -- simulator --> N["Fake answer through the<br/>provider's real parser"]
    M -- live --> O["Provider API<br/>(Africa's Talking SMS / WhatsApp,<br/>Meta WhatsApp Cloud API)"]
    N --> P["Sent / Retrying / Failed"]
    O --> P
    O -. delivery report .-> Q["callback.php<br/>(token, signature, body cap)"]
    N -. simulated report .-> Q
    Q --> R["Status: Delivered / Failed<br/>(monotonic, per provider)"]
    S["Scheduled task process_queue<br/>(every minute)"] --> T["Due rows: Queued, Quiet hours,<br/>Retrying (with backoff)"]
    T --> M
```

1. Moodle calls `send_message()` for every notification routed to this output.
2. The user must be active (not deleted, suspended or `nologin`) and hold `message/africastalking:receive`.
3. A channel is used only if the user has a valid number, the notification type is on the admin
   allow-list, the channel is enabled site-wide and the user opted into it.
4. The text is composed and fitted (SMS part limit or WhatsApp character limit), and the cost estimated.
5. The daily cap and the user's quiet hours decide whether the row is Capped, held, queued or sent now.
6. The transport either sends through the provider (live) or fakes the answer (simulator).
7. Delivery reports arrive at `callback.php` and move the row to Delivered or Failed.
8. The `process_queue` task sends queued, held and retrying rows when they are due, and in simulator
   mode also plays the simulated delivery reports.

## Requirements

- Moodle 4.5 LTS to 5.0 (`$plugin->requires = 2024100700`; uses the DI hooks and `\core\clock` added in 4.5).
- PHP 8.2 or later.
- Moodle cron running (for the queue task, retries and the Outbox purge).
- For live sending only: an Africa's Talking account and/or a Meta WhatsApp Cloud API app.

## Installation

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
The install registers the message processor and generates a random 40-character delivery-report
token.

## Configuration

Quick start:

1. *Site administration > Messaging > Notification settings*: check that **SMS & WhatsApp** is enabled.
2. *Site administration > Messaging > SMS & WhatsApp*: keep **Simulator** mode while you try it.
   Choose the channels, the notification types, the SMS length, quiet hours, the daily cap and prices.
3. Students: *Preferences > Notification preferences > SMS & WhatsApp* (cog icon). Enter a mobile
   number, switch SMS and/or WhatsApp on, and set quiet hours.
4. *Site administration > Messaging > SMS & WhatsApp Outbox*: watch the messages.

### All admin settings

All settings live under *Site administration > Messaging > SMS & WhatsApp* and are stored as
`message_africastalking | <name>`.

#### General

| Setting | Name | Default | What it does |
|---|---|---|---|
| Mode | `mode` | Simulator | **Simulator: log only, never send** records every message and fakes provider answers and delivery reports. **Live: send through the providers** sends for real. |
| Allow SMS | `channel_sms` | Yes | Turns the SMS channel on site-wide. |
| Allow WhatsApp | `channel_whatsapp` | Yes | Turns the WhatsApp channel on site-wide. |
| WhatsApp provider | `whatsappprovider` | Meta WhatsApp Cloud API | Which API sends WhatsApp: Meta WhatsApp Cloud API or Africa's Talking WhatsApp. |

#### Africa's Talking

Used for SMS, and for WhatsApp when "Africa's Talking WhatsApp" is the WhatsApp provider.

| Setting | Name | Default | What it does |
|---|---|---|---|
| Environment | `at_environment` | Sandbox | Sandbox (`api.sandbox.africastalking.com`, messages go to the AT simulator app) or Production (`api.africastalking.com`). |
| Username | `at_username` | `sandbox` | Your Africa's Talking app username. |
| API key | `at_apikey` | empty | From the AT dashboard. Password field with unmask. |
| Sender ID / shortcode | `at_senderid` | empty | Registered alphanumeric sender ID (up to 11 characters) or shortcode. Empty uses the AT default. |
| WhatsApp business number | `at_wanumber` | empty | The WhatsApp number registered with AT, in E.164 format. |
| WhatsApp endpoint | `at_whatsappurl` | `https://chat.africastalking.com/whatsapp/message/send` | AT WhatsApp send endpoint. Check it against your account documentation. |

#### Meta WhatsApp Cloud API

| Setting | Name | Default | What it does |
|---|---|---|---|
| Phone number ID | `meta_phonenumberid` | empty | The WhatsApp Business phone number ID (not the phone number). |
| Access token | `meta_accesstoken` | empty | A permanent system-user token with `whatsapp_business_messaging`. Password field with unmask. |
| Graph API version | `meta_apiversion` | `v21.0` | Graph API version in the request URL. |
| App secret | `meta_appsecret` | empty | Used to check the `X-Hub-Signature-256` signature of status webhooks. Password field with unmask. |
| Webhook verify token | `meta_verifytoken` | empty | Any random string; enter the same value in the Meta webhook configuration. |

#### Delivery reports

Not a setting: this section shows the three callback URLs (one per provider), each with the secret
token, ready to paste into the provider's delivery-report or webhook setting.

#### Notification types

| Setting | Name | Default | What it does |
|---|---|---|---|
| Notifications sent to phones | `allowedtypes` | Assignment notifications, due soon, overdue, forum posts, grade notifications, personal messages | Multi-select of every message provider on the site. Only these types can go out by SMS or WhatsApp. Users still choose per type. |

#### Message content

| Setting | Name | Default | What it does |
|---|---|---|---|
| Maximum SMS length | `smsmaxsegments` | 2 parts (306 GSM-7 / 134 Unicode characters) | 1 to 6 parts. Longer messages are shortened at a word boundary with an ellipsis. Every part is billed as one SMS. |
| Maximum WhatsApp length | `whatsappmaxchars` | 1000 | Characters (WhatsApp allows up to 4096). |
| Keep SMS in GSM-7 | `gsmfriendly` | Yes | Replaces curly quotes, dashes and ellipses with plain equivalents. |
| Prefix with site name | `includesitename` | Yes | Starts every message with the site short name. |
| Add link to SMS | `includelink_sms` | No | Appends the notification link to SMS (about 60 characters). |
| Add link to WhatsApp | `includelink_whatsapp` | Yes | Appends the notification link to WhatsApp messages. |

#### Recipients

| Setting | Name | Default | What it does |
|---|---|---|---|
| Default country | `defaultcountry` | Kenya (+254) | Country for numbers typed without a country code. Choices: KE, NG, UG, TZ, RW, ZA, GH. |
| Fall back to profile phone | `useprofilephone` | Yes | If a user has not entered a number, use the profile mobile phone, then phone field. |
| Default quiet hours start | `quietstart` | 21:00 | HH:MM in each user's timezone. Leave start and end empty for no default quiet hours. |
| Default quiet hours end | `quietend` | 06:30 | HH:MM in each user's timezone. |
| Daily limit per user | `dailycap` | 5 | Most messages one user gets per local day. 0 = no limit. |

#### Cost estimates

| Setting | Name | Default | What it does |
|---|---|---|---|
| Currency | `currency` | USD | ISO 4217 code for estimates. |
| SMS price per part | `smscosts` | `KE=0.0065`, `NG=0.0230`, `UG=0.0180`, `TZ=0.0150`, `RW=0.0150`, `ZA=0.0200`, `GH=0.0280` | One line per country: ISO code = price per SMS part. The defaults are placeholders; copy your rate card. |
| WhatsApp price per message | `whatsappcost` | 0.0100 | Estimate per WhatsApp message. |

#### Delivery and retries

| Setting | Name | Default | What it does |
|---|---|---|---|
| Send immediately | `deliverimmediately` | Yes | Send as soon as the notification fires. When off, the queue task sends messages (every minute). |
| Maximum attempts | `maxattempts` | 5 | 1 to 10 attempts before a message with temporary errors is marked failed. |
| First retry after | `retrybase` | 1 minute | Wait before the first retry; it doubles after each failed attempt, up to 6 hours. |
| Keep Outbox for (days) | `retentiondays` | 180 | Older Outbox rows are deleted by a daily task. |

### Going live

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
4. Switch *Mode* to **Live**. The processor reports "not configured" if no enabled channel's provider
   has credentials, so nothing is sent half-configured.

Credentials live in Moodle's config table (password-unmask fields). They are never logged.
Rejected callbacks are logged without the token.

## Simulator mode and demo data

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
It refuses to run in live mode. Run it only on a test site: it changes user preferences and sends
notifications in the course.

## Usage by role

### Site admin

- Configure the plugin (see [Configuration](#configuration)); start in simulator mode.
- Pick which notification types may reach phones, the SMS length, the daily cap and prices.
- Open the **Outbox** (*Site administration > Messaging > SMS & WhatsApp Outbox*) to watch messages,
  filter by status and channel, see spend, and use **Retry**, **Process queue now** and (in simulator
  mode) **Simulate delivery reports**.
- To stop paid sends for a group of users, prohibit `message/africastalking:receive` for their role.
- Managers have `:viewoutbox` and `:managequeue` by default, so a non-admin manager can run the Outbox too.

### Teacher

Nothing to set up. Everything a teacher already does that makes Moodle send a notification (posting
in the Announcements forum, releasing grades, setting assignment due dates, sending a direct message)
reaches students' phones when the type is on the admin allow-list and the student has opted in.
Teachers can opt in for their own notifications in the same way as students.

### Student

1. Go to *Preferences > Notification preferences*.
2. Click the cog next to **SMS & WhatsApp**, enter a mobile number (a local number such as
   `0712 345 678` is fine), switch SMS and/or WhatsApp on, and set or turn off quiet hours.
3. Use the **SMS & WhatsApp** column to choose which notification types you want on your phone.

The settings dialog shows how many text messages you can receive per day. Everything is still
available in Moodle.

## Privacy and data

Implemented in [`classes/privacy/provider.php`](classes/privacy/provider.php).

The plugin stores each outgoing message in its Outbox (`message_africastalking_out`: recipient user
id, phone number, channel, text, status, estimated cost, timestamps) and five user preferences (mobile
number, SMS opt-in, WhatsApp opt-in, quiet hours start and end). In live mode the phone number and
message text are sent to Africa's Talking and/or Meta, both declared as external locations; in simulator
mode nothing leaves the server. Outbox rows are purged after the retention period (default 180 days).
The Privacy API provider exports and deletes all of it per user, per user list and per context.

## Security notes

- **Callback token.** Every delivery report must carry the secret token generated at install. It is
  compared with `hash_equals()` (constant time); a missing or wrong token gets `403`.
- **Meta signature.** When an app secret is set, the `X-Hub-Signature-256` header is checked as an
  HMAC-SHA256 of the raw body, again with `hash_equals()`. The Meta GET verification handshake only
  answers the challenge when the verify token matches.
- **Body cap.** `callback.php` reads at most 256 KB + 1 byte; larger bodies get `413`.
- **Report isolation.** A report only updates rows of the provider named in the URL, and status
  changes are monotonic (a late "Sent" never overwrites "Delivered").
- **Logging.** Rejected callbacks are written to the web server error log with the reason, provider
  and IP, never the token. Credentials are never logged.
- **Capabilities.** The Outbox requires `message/africastalking:viewoutbox`. Retry, process-queue and
  simulate actions require `message/africastalking:managequeue` and a valid sesskey. Both carry
  RISK_PERSONAL because they expose phone numbers and message text.
- **Masking.** Phone numbers in the Outbox are masked to the country code and the last three digits
  (`+254••••••678`) unless the viewer chooses **Show full numbers**.
- **Credentials.** API keys, tokens and the app secret are stored in Moodle's config table in
  password-unmask fields.

## Testing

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

### Continuous integration

[`.github/workflows/moodle-ci.yml`](.github/workflows/moodle-ci.yml) runs
[moodle-plugin-ci](https://github.com/moodlehq/moodle-plugin-ci) on every push to `main`, every tag
`v*` and every pull request, on three combinations:

| PHP | Moodle | Database |
|---|---|---|
| 8.2 | 4.5 (`MOODLE_405_STABLE`) | PostgreSQL |
| 8.3 | 5.0 (`MOODLE_500_STABLE`) | PostgreSQL |
| 8.3 | 5.0 (`MOODLE_500_STABLE`) | MySQL |

Steps: PHP lint, Moodle code checker (`phpcs`, zero warnings), PHPDoc checker, validate, upgrade
savepoints, Mustache lint, Grunt (allowed to fail; the plugin has no AMD modules) and PHPUnit
(`--fail-on-warning`).

## Status and roadmap

Beta (0.1.1). Simulator mode is complete and covered by the test suite. The live providers follow the
providers' API documentation but have not yet been proven against production accounts; please
[open an issue](https://github.com/MartinPirate/moodle-message_africastalking/issues) if you run one live.

### Not done yet

- WhatsApp **template** messages (needed for Meta business-initiated messages outside the 24 h window).
- WhatsApp-first with SMS fallback when the WhatsApp message fails.
- Per-country price import from the provider's rate card (prices are typed in by hand).
- Behat tests for the preferences modal and the Outbox page.

## Contributing and issues

Report bugs and feature requests at <https://github.com/MartinPirate/moodle-message_africastalking/issues>.
Pull requests are welcome: keep the Moodle coding style, add PHPUnit tests for new behaviour, and make
sure the CI workflow passes. A new provider is one class implementing `provider` plus a line in
`provider\registry`.

## Licence

GNU GPL v3 or later. See [LICENSE](LICENSE).

## Author

Martin Kiragu, <https://github.com/MartinPirate>
