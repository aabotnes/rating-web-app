<?php
// Copy this file to config.php and adjust. config.php is never committed.

return [
    'app_name'         => 'AbotRate',

    // Public address of the site, used in emails, invite links and notifications (no trailing slash).
    // e.g. https://rating.yourname.myds.me, or https://yourname.myds.me/vault under an alias.
    // Visits to another address that serves this app (an old alias) are sent here.
    'base_url'         => 'https://rating.yourname.myds.me',

    // The URL folder the app lives in. Leave empty: it is detected (e.g. /rating). Set only to override.
    'base_path'        => '',

    // true: pretty URLs (/login) via .htaccess on Apache. false: index.php?r=/login (works everywhere).
    'pretty_urls'      => true,

    // The one and only site admin. Admin rights come from this email alone.
    'admin_email'      => 'aabotnes@hotmail.com',
    'admin_name'       => 'Andrè',

    'timezone'         => 'Europe/Oslo',
    'default_language' => 'en',          // en | nb
    'default_theme'    => 'system',         // system | light | dark (for guests and new accounts)

    // Redirect http -> https and send HSTS. Disabled automatically on localhost.
    'force_https'      => true,

    // Set true only when a reverse proxy (e.g. DSM's) sits in front and sets X-Forwarded-*.
    'trust_proxy'      => false,

    // Where the database, sessions, uploads and logs live. Must be writable by the web server user
    // and must NOT be inside public/.
    'data_dir'         => __DIR__ . '/data',

    // Outgoing email. null = disabled (approvals and resets are handled in the app).
    // Example: ['host' => 'smtp.gmail.com', 'port' => 587, 'secure' => 'tls',
    //           'username' => 'you@gmail.com', 'password' => 'app-password', 'from' => 'you@gmail.com']
    'smtp'             => null,


    // Currency for new vaults (each vault can change its own): NOK | SEK | DKK | EUR | USD | GBP
    'currency'         => 'NOK',

    // One login for all the Abot apps on the NAS (AbotVault, planner, AbotRate). null = off: this app
    // keeps its own logins. See SHARED-LOGIN.md before switching it on.
    // 'shared_login' => [
    //     'db'            => '/volume1/abot-accounts/accounts.sqlite', // the same file in every app
    //     'app'           => 'rating',                                  // vault | planner | rating
    //     'cookie_domain' => 'abotnas.myds.me',                        // the parent domain of all apps
    //     'auto_approve'  => true,                                     // approved in another app = approved here
    // ],
    'shared_login'     => null,
];
