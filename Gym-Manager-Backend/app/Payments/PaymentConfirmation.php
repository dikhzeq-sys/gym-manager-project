<?php

namespace App\Payments;

final readonly class PaymentConfirmation
{
    public function __construct(
        public string $provider,
        public string $eventId,
        public string $reference,
        public int $amountMinor,
        public string $currency,
        public string $status,
    ) {}
}
