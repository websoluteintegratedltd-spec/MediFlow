<?php
declare(strict_types=1);

/** Tiny SMTP sink for tests: php tests/fake_smtp.php PORT OUTFILE — accepts one message, writes the whole dialogue. */
if (PHP_SAPI !== 'cli') {
    exit;
}
[$port, $out] = [(int) ($argv[1] ?? 2525), (string) ($argv[2] ?? 'smtp.eml')];
$server = stream_socket_server("tcp://127.0.0.1:$port", $errno, $errstr);
if (!$server) {
    fwrite(STDERR, "listen failed: $errstr\n");
    exit(1);
}
$c = stream_socket_accept($server, 30);
if (!$c) {
    exit(1);
}
$log = '';
$say = static function (string $s) use ($c, &$log) {
    fwrite($c, $s . "\r\n");
    $log .= "S: $s\r\n";
};
$say('220 fake.smtp ready');
$data = false;
while (($line = fgets($c)) !== false) {
    $log .= $line;
    if ($data) {
        if ($line === ".\r\n") {
            $data = false;
            $say('250 queued');
        }
        continue;
    }
    $cmd = strtoupper(substr(trim($line), 0, 4));
    match (true) {
        $cmd === 'EHLO' => $say("250-fake.smtp\r\n250 AUTH LOGIN"),
        $cmd === 'AUTH' => $say('334 VXNlcm5hbWU6'),
        $cmd === 'MAIL' || $cmd === 'RCPT' => $say('250 ok'),
        $cmd === 'DATA' => ($data = true) && $say('354 go ahead'),
        $cmd === 'QUIT' => $say('221 bye'),
        default => $say(str_contains($log, 'S: 334 VXNlcm5hbWU6') && !str_contains($log, 'S: 334 UGFzc3dvcmQ6') ? '334 UGFzc3dvcmQ6' : '235 authenticated'),
    };
    if ($cmd === 'QUIT') {
        break;
    }
}
file_put_contents($out, $log);
fclose($c);
