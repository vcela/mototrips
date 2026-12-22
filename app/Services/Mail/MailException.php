<?php

namespace App\Services\Mail;

final class MailException extends \RuntimeException
{
    /**
     * The server refused because we are sending too much (hosting quota/rate
     * limit), not because of one bad address. Sending must stop, not move on.
     */
    public function isLimit(): bool
    {
        return in_array($this->getCode(), [421, 450, 451, 452], true)
            || preg_match('/limit|quota|rate|too many|exceeded|překroč/i', $this->getMessage()) === 1;
    }

    /** One recipient is bad (unknown mailbox, rejected address) — skip it, keep going. */
    public function isRecipient(): bool
    {
        return in_array($this->getCode(), [501, 550, 551, 553], true) && !$this->isLimit();
    }
}
