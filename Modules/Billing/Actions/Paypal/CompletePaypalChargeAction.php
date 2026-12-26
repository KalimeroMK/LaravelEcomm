<?php

declare(strict_types=1);

namespace Modules\Billing\Actions\Paypal;

use Omnipay\Common\Message\ResponseInterface;
use Omnipay\PayPal\RestGateway;

readonly class CompletePaypalChargeAction
{
    /**
     * Take the money for a payment the buyer has approved on PayPal.
     */
    public function execute(string $paymentId, string $payerId): ResponseInterface
    {
        return app(RestGateway::class)->completePurchase([
            'transactionReference' => $paymentId,
            'payerId' => $payerId,
        ])->send();
    }
}
