<?php

namespace Atwx\Checkout\Tests\Fixture;

use Atwx\Checkout\Component\CheckoutComponent;
use Atwx\Checkout\Component\CheckoutContext;
use Atwx\Checkout\Model\Order;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Dev\TestOnly;

/** Refuses every order while placing it, after the other components have written their part. */
class VetoComponent extends CheckoutComponent implements TestOnly
{
    protected function getFields(CheckoutContext $context): array
    {
        return [];
    }

    protected function applyData(Order $cart, array $data, CheckoutContext $context): void
    {
        $result = ValidationResult::create();
        $result->addError('Diese Bestellung nehmen wir nicht an.');
        throw new ValidationException($result);
    }
}
