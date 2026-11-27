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
];
