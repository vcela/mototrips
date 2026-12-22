<?php

namespace App\Services\Mail;

/**
 * Minimal SMTP client over a raw socket — no PHPMailer, same no-dependency
 * house style as the Stripe/OpenAI clients. Covers what a hosting mailbox
 * needs: implicit TLS (465) or STARTTLS (587), AUTH LOGIN, one connection
 * reused for a whole batch (RSET between messages).
 */
final class Smtp
{
    private const TIMEOUT = 20;

    /** @var resource|null */
    private $socket = null;

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $secure, // ssl | tls | none
        private readonly string $user,
        private readonly string $pass,
    ) {
    }

    public function send(string $from, string $to, string $message): void
    {
        if ($this->socket === null) {
            $this->open();
        } else {
            $this->command('RSET', [250]);
        }
        $this->command('MAIL FROM:<' . $from . '>', [250]);
        $this->command('RCPT TO:<' . $to . '>', [250, 251]);
        $this->command('DATA', [354]);
        // Dot-stuffing: a line starting with "." would otherwise end the message.
        $body = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $message));
        $this->command(str_replace("\n", "\r\n", $body) . "\r\n.", [250], 'DATA');
    }

    public function close(): void
    {
        if ($this->socket !== null) {
            @fwrite($this->socket, "QUIT\r\n");
            @fclose($this->socket);
            $this->socket = null;
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    private function open(): void
    {
        $remote = ($this->secure === 'ssl' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $socket = @stream_socket_client($remote, $errno, $errstr, self::TIMEOUT);
        if (!$socket) {
            throw new MailException("Nelze se připojit k SMTP $this->host:$this->port ($errstr)");
        }
        stream_set_timeout($socket, self::TIMEOUT);
        $this->socket = $socket;

        $this->expect([220]);
        $helo = gethostname() ?: 'localhost';
        $this->command("EHLO $helo", [250]);
        if ($this->secure === 'tls') {
            $this->command('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new MailException('SMTP: nepodařilo se zapnout šifrování (STARTTLS).');
            }
            $this->command("EHLO $helo", [250]);
        }
        if ($this->user !== '') {
            $this->command('AUTH LOGIN', [334]);
            $this->command(base64_encode($this->user), [334]);
            $this->command(base64_encode($this->pass), [235], 'AUTH');
        }
    }

    /** @param int[] $ok */
    private function command(string $line, array $ok, ?string $logAs = null): string
    {
        if (@fwrite($this->socket, $line . "\r\n") === false) {
            $this->socket = null;
            throw new MailException('SMTP: spojení se přerušilo.');
        }
        return $this->expect($ok, $logAs ?? strtok($line, ' '));
    }

    /** @param int[] $ok */
    private function expect(array $ok, string $after = 'connect'): string
    {
        $reply = '';
        while (($line = fgets($this->socket, 1024)) !== false) {
            $reply .= $line;
            // "250-..." continues, "250 ..." is the last line of the reply.
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($reply, 0, 3);
        if (!in_array($code, $ok, true)) {
            $msg = trim(preg_replace('/\s+/', ' ', $reply)) ?: 'žádná odpověď';
            throw new MailException("SMTP ($after): $msg", $code);
        }
        return $reply;
    }
}
