<?php

namespace App\Domain\Notifications;

use App\Domain\Notifications\Contracts\SmsChannelInterface;

final class NullSmsChannel implements SmsChannelInterface
{
    public function send(string $phone, string $message, array $context = []): bool
    {
        return false;
    }
}
