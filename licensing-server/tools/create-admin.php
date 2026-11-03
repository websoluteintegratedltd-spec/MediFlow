<?php
declare(strict_types=1);

/** Create a Web Solute console user:  php tools/create-admin.php "Full Name" email@websolute.com.ng */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
require dirname(__DIR__) . '/src/bootstrap.php';
[$_, $name, $email] = $argv + [null, null, null];
if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php tools/create-admin.php \"Full Name\" email\n");
    exit(1);
}
$pw = getenv('WSL_ADMIN_PASSWORD') ?: null;
if (!$pw) {
    fwrite(STDOUT, 'Password (min 12 chars): ');
    $pw = trim((string) fgets(STDIN));
}
if (strlen($pw) < 12) {
    fwrite(STDERR, "Password too short.\n");
    exit(1);
}
q('INSERT INTO admins (name, email, password_hash, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP())', [$name, strtolower($email), password_hash($pw, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT)]);
echo "Admin created: $email\n";
