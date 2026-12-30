<?php

namespace App\Payments;

use Illuminate\Http\Request;

interface Gateway
{
    /**
     * Start or resume the same hosted checkout idempotently for this reference.
     *
     * @throws GatewayUnavailable on a temporary provider failure
     */
    public function checkout(string $reference, int $amount, string $currency): string;

    /**
     * Translate only a provider-authenticated event, with provider-validated monetary data.
     *
     * @throws GatewayUnavailable if the provider cannot be reached for verification
     */
    public function verify(Request $request): ?PaymentConfirmation;
}
