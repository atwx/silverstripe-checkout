<?php

namespace Atwx\Checkout\Component;

use Atwx\Checkout\Model\Order;
use SilverStripe\Forms\EmailField;
use SilverStripe\Forms\TextField;

/** E-mail (required) and phone. */
class ContactComponent extends CheckoutComponent
{
    public function getHeading(CheckoutContext $context): ?string
    {
        return _t(self::class . '.Heading', 'Kontakt');
    }

    protected function getFields(CheckoutContext $context): array
    {
        return [
            EmailField::create('Email', _t(self::class . '.Email', 'E-Mail'), $context->member?->Email),
            TextField::create('Phone', _t(self::class . '.Phone', 'Telefon (optional)')),
        ];
    }

    protected function getRequiredFields(CheckoutContext $context, array $data): array
    {
        return ['Email'];
    }

    protected function applyData(Order $cart, array $data, CheckoutContext $context): void
    {
        $cart->CustomerEmail = self::value($data, 'Email');
        $cart->CustomerPhone = self::value($data, 'Phone');
    }
}
