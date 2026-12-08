<?php
// Copy to private/config.php (OUTSIDE public_html if your host allows it) and fill with
// the MySQL database + user you created in cPanel > MySQL Databases. Never commit config.php.
return [
  // cPanel shared hosting: host is almost always 'localhost', db/user are prefixed with your cPanel username, e.g. myuser_booth
  'db_host' => 'localhost',
  'db_port' => 3306,
  'db_name' => 'myuser_boothclone',
  'db_user' => 'myuser_boothclone',
  'db_pass' => 'CHANGE_ME',
  // Local development alternative (if you run PHP locally): 'sqlite:/absolute/path/booth.db'
  'db_dsn_override' => '',
  'app_env' => 'production',           // 'development' shows dev verify/reset tokens in API responses + mail log
  'app_url' => 'https://app.sbphotobooth.my.id',
  // Your OWN accounts' TEST keys (same rules as replica-backend: test mode first, user creates accounts)
  'stripe_secret_key' => '',           // sk_test_...
  'stripe_webhook_secret' => '',       // whsec_...
  'resend_api_key' => '',
  'mail_from' => 'Booth Clone <no-reply@example.com>',
  'cron_secret' => 'CHANGE_ME_LONG_RANDOM',  // protects cron.php from public triggering
];
