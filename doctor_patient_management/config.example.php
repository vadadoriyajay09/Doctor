<?php
/**
 * Copy this file to config.php and fill in your own values.
 * config.php is ignored by git, so upload it to the server by hand.
 */
return [
    // Database (from cPanel > MySQL Databases)
    'db_host' => 'localhost',
    'db_port' => 3306,
    'db_name' => '',
    'db_user' => '',
    'db_pass' => '',

    // Long random text. Signs share links and OTP codes. Generate one with:
    //   php -r "echo bin2hex(random_bytes(32));"
    'app_key' => '',

    // Public address of this folder, without a trailing slash.
    // Used in booking links, WhatsApp messages and SMS.
    'app_url' => 'https://example.com/doctor_patient_management',

    'timezone' => 'Asia/Kolkata',

    // SMS gateway:
    //   'log'     = test mode. Nothing is sent; messages go to storage/logs/sms.log.php
    //   'smsgate' = SMS Gateway for Android (https://sms-gate.app), your own phone + SIM
    'sms_driver' => 'log',

    // While testing, only these numbers get real SMS. Everyone else stays in test mode.
    // Empty list [] = live for all patients.
    'sms_only_to' => ['+91XXXXXXXXXX'],

    'smsgate_url' => 'https://api.sms-gate.app/3rdparty/v1',
    'smsgate_username' => '',
    'smsgate_password' => '',
    'smsgate_sim' => null,            // 1 or 2 on a dual-SIM phone, null = app default
    'smsgate_webhook_key' => '',      // App: Settings > Webhooks > Signing Key

    // OTP rules
    'otp_expiry_minutes' => 5,
    'otp_resend_seconds' => 60,
    'otp_max_attempts' => 5,
    'otp_max_per_mobile_hour' => 5,
    'otp_max_per_ip_hour' => 30,

    // Days a WhatsApp prescription or bill link keeps working
    'share_link_days' => 7,
];
