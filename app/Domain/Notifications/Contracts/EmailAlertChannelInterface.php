<?php

namespace App\Domain\Notifications\Contracts;

interface EmailAlertChannelInterface
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function send(string $email, string $subject, string $body, array $context = []): bool;
}
