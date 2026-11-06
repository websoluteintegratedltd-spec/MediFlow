<?php
declare(strict_types=1);

namespace MediFlow\Services;

use RuntimeException;

/** Minimal SMTP client (RFC 5321): EHLO, STARTTLS or implicit TLS, AUTH LOGIN, one message per connection. */
final class SmtpClient
{
    /** @var resource|null */
    private $sock = null;

    public function __construct(
        private string $host,
        private int $port,
        private string $encryption, // tls (STARTTLS), ssl (implicit TLS) or none
        private string $username,
        private string $password,
        private int $timeout = 15,
    ) {
        if ($host === '' || $port < 1) {
            throw new RuntimeException('SMTP host and port are not configured.');
        }
    }

    public function send(string $from, string $to, string $encodedSubject, string $body, array $headers): void
    {
        $remote = ($this->encryption === 'ssl' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $this->host]]);
        $sock = @stream_socket_client($remote, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) {
            throw new RuntimeException("Could not connect to the SMTP server ($errstr).");
        }
        $this->sock = $sock;
        stream_set_timeout($sock, $this->timeout);
        try {
            $this->expect(220);
            $ehloHost = preg_replace('/[^A-Za-z0-9.-]/', '', (string) ($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
            $this->cmd("EHLO $ehloHost", 250);
            if ($this->encryption === 'tls') {
                $this->cmd('STARTTLS', 220);
                if (!stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new RuntimeException('Could not start TLS with the SMTP server.');
                }
                $this->cmd("EHLO $ehloHost", 250);
            }
            if ($this->username !== '') {
                $this->cmd('AUTH LOGIN', 334);
                $this->cmd(base64_encode($this->username), 334);
                $this->cmd(base64_encode($this->password), 235, true);
            }
            $this->cmd("MAIL FROM:<$from>", 250);
            $this->cmd("RCPT TO:<$to>", [250, 251]);
            $this->cmd('DATA', 354);
            $msg = 'Date: ' . date('r') . "\r\nTo: <$to>\r\nSubject: $encodedSubject\r\nMessage-ID: <" . bin2hex(random_bytes(12)) . '@' . (explode('@', $from)[1] ?? 'localhost') . ">\r\n";
            foreach ($headers as $k => $v) {
                $msg .= "$k: $v\r\n";
            }
            $msg .= "\r\n" . str_replace("\n", "\r\n", $body);
            $msg = preg_replace('/^\./m', '..', $msg); // dot-stuffing
            $this->cmd($msg . "\r\n.", 250);
            $this->cmd('QUIT', 221);
        } finally {
            fclose($sock);
            $this->sock = null;
        }
    }

    private function cmd(string $line, int|array $expect, bool $secret = false): string
    {
        fwrite($this->sock, $line . "\r\n");
        return $this->expect($expect, $secret ? '[credentials]' : strtok($line, "\r\n"));
    }

    private function expect(int|array $codes, string $after = 'connect'): string
    {
        $resp = '';
        while (($l = fgets($this->sock, 1024)) !== false) {
            $resp .= $l;
            if (strlen($l) < 4 || $l[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($resp, 0, 3);
        if (!in_array($code, (array) $codes, true)) {
            throw new RuntimeException('SMTP server rejected "' . mb_substr($after, 0, 40) . '": ' . trim(mb_substr($resp, 0, 160)));
        }
        return $resp;
    }
}
