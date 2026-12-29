<?php
// Super-admin panel settings (clients.php).
// Create your password hash on the server (do not type the password into a file):
//   php -r "echo password_hash('YOUR-NEW-PASSWORD', PASSWORD_BCRYPT), PHP_EOL;"
// Paste the output between the quotes below. Until then, login is disabled.
return [
    'password_hash' => '$2y$10$zrxuY20O982kDHY/77I6N.JoWl1SsedC004X5KL5KqJSDzAvB4Y4y',
    'base_domain'   => 'optms.co.in',
];
