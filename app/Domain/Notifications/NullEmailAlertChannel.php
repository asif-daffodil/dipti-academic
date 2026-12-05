<?php

namespace App\Domain\Notifications;

use App\Domain\Notifications\Contracts\EmailAlertChannelInterface;

final class NullEmailAlertChannel implements EmailAlertChannelInterface
{
    public function send(string $email, string $subject, string $body, array $context = []): bool
    {
        return false;
    }
}
