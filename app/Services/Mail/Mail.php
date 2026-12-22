<?php

declare(strict_types=1);

namespace App\Services\Mail;

/**
 * Account e-mails. Sends through SMTP when SMTP_HOST is set, otherwise with PHP mail().
 * On a developer machine (APP_ENV=local) without SMTP nothing leaves the PC: the text goes to storage/logs/mail.log.
 */
final class Mail
{
    /** Plain-text message; returns false when it could not be sent (the reason is in the PHP log). */
    public static function send(string $to, string $subject, string $text): bool
    {
        $from = (string) config('mail_from');
        $smtp = (string) config('smtp_host');
        if ($smtp === '' && config('env') === 'local') {
            file_put_contents(APP_ROOT . '/storage/logs/mail.log', date('c') . " TO: $to\nSUBJECT: $subject\n$text\n---\n", FILE_APPEND);
            return true;
        }
        $headers = [
            'From'                      => 'Moto Trips <' . $from . '>',
            'MIME-Version'              => '1.0',
            'Content-Type'              => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => 'base64',
        ];
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $body = rtrim(chunk_split(base64_encode($text), 76, "\n"));
        try {
            if ($smtp === '') {
                return mail($to, $encodedSubject, $body, $headers, '-f' . $from);
            }
            $all = [
                'Date'       => date(DATE_RFC2822),
                'To'         => $to,
                'Subject'    => $encodedSubject,
                'Message-ID' => '<' . bin2hex(random_bytes(16)) . '@' . (explode('@', $from)[1] ?? 'localhost') . '>',
            ] + $headers;
            $raw = '';
            foreach ($all as $k => $v) {
                $raw .= "$k: $v\n";
            }
            $client = new Smtp($smtp, (int) config('smtp_port'), (string) config('smtp_secure'), (string) config('smtp_user'), (string) config('smtp_pass'));
            $client->send($from, $to, $raw . "\n" . $body . "\n");
            return true;
        } catch (\Throwable $e) {
            error_log('Mail: ' . $e->getMessage());
            return false;
        }
    }
}
