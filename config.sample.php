<?php
return [
    // SQLite database file (created automatically on first run).
    // If your host allows it, point this to a folder outside the web root.
    'db'            => __DIR__ . '/data/rentals.sqlite',

    'username'      => 'admin',

    // First run: leave this empty, open the app in your browser, type the password
    // you want, and paste the hash it shows between the quotes below.
    'password_hash' => '',

    'currency'      => '€',

    // Only for the bank connection (FinTS): the FinTS service that talks to the banks for you
    // (a separate small web service, see its README) and the API key it gave this application.
    // The address must be https:// (http:// is only allowed for the same computer). Remove the // to use it.
    // 'fints_service' => ['url' => 'https://fints.example.org', 'key' => 'fsk_…'],
];
