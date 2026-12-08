<?php

namespace Atwx\Checkout\Component;

use Atwx\Checkout\Service\CheckoutService;
use SilverStripe\Forms\HiddenField;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\OptionsetField;

/**
 * Choice of the payment method (PaymentMethod) among
 * CheckoutService.payment_methods; a single method is only shown.
 */
class PaymentMethodComponent extends CheckoutComponent
{
    public function getHeading(CheckoutContext $context): ?string
    {
        return _t(self::class . '.Heading', 'Zahlungsart');
    }

    protected function getFields(CheckoutContext $context): array
    {
        $methods = CheckoutService::singleton()->paymentMethods();
        if (count($methods) > 1) {
            return [OptionsetField::create('PaymentMethod', '', $methods, array_key_first($methods))];
        }
        return [
            LiteralField::create('PaymentMethodLabel', '<p class="checkout-payment-method">'
                . htmlspecialchars((string) reset($methods), ENT_QUOTES) . '</p>'),
            HiddenField::create('PaymentMethod', '', array_key_first($methods)),
        ];
    }

    protected function getRequiredFields(CheckoutContext $context, array $data): array
    {
        return ['PaymentMethod'];
    }
}
