<?php

namespace App\Domain\Notifications\Contracts;

interface SmsChannelInterface
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function send(string $phone, string $message, array $context = []): bool;
}
