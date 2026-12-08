<?php

namespace Atwx\Checkout\Tests\Fixture;

use Atwx\Checkout\Component\CheckoutComponent;
use Atwx\Checkout\Component\CheckoutContext;
use Atwx\Checkout\Model\Order;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Dev\TestOnly;
use SilverStripe\Forms\TextField;

/** A project component: a required purchase order reference, stored with the note. */
class ReferenceComponent extends CheckoutComponent implements TestOnly
{
    public function getHeading(CheckoutContext $context): ?string
    {
        return 'Bestellreferenz';
    }

    protected function getFields(CheckoutContext $context): array
    {
        return [TextField::create('OrderReference', 'Ihre Bestellnummer')];
    }

    protected function getRequiredFields(CheckoutContext $context, array $data): array
    {
        return ['OrderReference'];
    }

    protected function validateData(array $data, CheckoutContext $context, ValidationResult $result): void
    {
        $reference = self::value($data, 'OrderReference');
        if ($reference !== '' && !preg_match('/^PO-\d+$/', $reference)) {
            $result->addFieldError('OrderReference', 'Bitte im Format PO-1234 angeben.');
        }
    }

    protected function applyData(Order $cart, array $data, CheckoutContext $context): void
    {
        $cart->CustomerNote = trim($cart->CustomerNote . "\nReferenz: " . self::value($data, 'OrderReference'));
    }
}
