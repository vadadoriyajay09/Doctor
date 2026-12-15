# SMS setup

## Why not OpenSMS

The hosted OpenSMS API (opensms.io) is a prepaid, wallet-based service for African countries. It does not send through your own Android phone. Other projects with the same name only work inside a local network, so a website on USBHost cannot reach them.

This app uses **SMS Gateway for Android** (https://sms-gate.app) instead. It sends through your phone and SIM, has a free hosted REST API, and needs no Node.js. Its site describes a free tier funded by donations; we found no monthly message quota in its documentation. Your mobile plan's own SMS charges and daily limits still apply.

## Read this first: Indian rules

TRAI's 2025 amendment to the commercial communication rules (TCCCPR) says no sender may send commercial communication unless registered with a telecom operator, and that messages from unregistered senders are treated as unsolicited.

- If five or more people complain within ten days, the operator suspends the sender's outgoing services while it investigates.
- A first violation bars outgoing services on all the sender's numbers for 15 days. A repeat disconnects them for one year.

A clinic sending OTPs and reminders from an ordinary SIM without DLT registration is therefore at risk. Ask your telecom operator or a lawyer before going live. To lower the risk, use a separate SIM, not the clinic's main number, and message only patients who gave their number. The fully compliant route is DLT registration with a registered SMS provider.

Source: https://trai.gov.in/sites/default/files/2025-02/Regulation_12022025_0.pdf

## Phone

1. Install SMS Gateway for Android from the link on https://docs.sms-gate.app and allow the SMS permission.
2. Turn on **Cloud Server**, then tap **Start Service** and keep the default **Sign Up** tab.
3. The app shows a username and password. These are your API details.
4. Turn off battery optimisation for the app. Keep the phone charged and online.

## Website

In `config.php`:

```php
'sms_driver' => 'smsgate',
'sms_only_to' => ['+91XXXXXXXXXX'],   // your own number, for testing
'smsgate_username' => 'from the app',
'smsgate_password' => 'from the app',
'smsgate_sim' => 1,   // only for a dual-SIM phone
```

Sign in as a doctor, open **SMS Log** and click **Send test SMS**. It can only go to the first number in `sms_only_to`. All other numbers stay in test mode and receive nothing.

When you are ready to message patients, change it to `'sms_only_to' => []`.

## What the statuses mean

- **Pending**: the gateway accepted the message. It is not yet sent or delivered.
- **Sent**: the mobile network accepted it from the phone.
- **Delivered**: the patient's phone confirmed it.
- **Failed**: it was not sent; the reason is shown.
- **Test, not sent**: the number is outside `sms_only_to`, or `sms_driver` is `log`.

## Sending SMS from another page

```php
require_once 'db.php';

$accepted = send_sms($patient['mobile'], 'Your report is ready.', 'report', current_hospital_id());
```

`true` means accepted, not delivered. For an OTP use `send_otp($mobile, 'purpose')` and `verify_otp($mobile, 'purpose', $code)`.

## Delivery status

**SMS Log > Check delivery status** works without more setup. For automatic updates:

1. In the app, open Settings > Webhooks > Signing Key and copy the key to `smsgate_webhook_key` in `config.php`.
2. Register one webhook for each event: `sms:sent`, `sms:delivered`, `sms:failed`. Replace the username, password and address:

```
curl -X POST -u "USERNAME:PASSWORD" -H "Content-Type: application/json" -d '{"url": "https://YOUR-SITE/sms_webhook.php", "event": "sms:delivered"}' https://api.sms-gate.app/3rdparty/v1/webhooks
```

## Changing provider later

Write a class with the two methods of `SmsGateway` in `lib/sms.php` and add it to `sms_gateway()`. No other file changes.
