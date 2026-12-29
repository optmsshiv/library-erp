<?php
// Super-admin panel settings (clients.php).
// Create your password hash on the server (do not type the password into a file):
//   php -r "echo password_hash('YOUR-NEW-PASSWORD', PASSWORD_BCRYPT), PHP_EOL;"
// Paste the output between the quotes below. Until then, login is disabled.
return [
    'password_hash' => '$2y$10$Op7GlJ8xSPsyMsgGhWRrTeKAm.fgolLrSWvuYtbxL4l.8aFOf/J0y',
    'base_domain'   => 'optms.co.in',
];
