<?php

declare(strict_types=1);

namespace Modules\Billing\Actions\Paypal;

use Modules\Billing\DTOs\PaypalDTO;
use Omnipay\Common\Message\ResponseInterface;
use Omnipay\PayPal\RestGateway;

readonly class CreatePaypalChargeAction
{
    public function execute(PaypalDTO $dto): ResponseInterface
    {
        return app(RestGateway::class)->purchase([
            'amount' => $dto->amount,
            'currency' => $dto->currency,
            'returnUrl' => $dto->returnUrl,
            'cancelUrl' => $dto->cancelUrl,
        ])->send();
    }
}
