<?php

namespace Atwx\Checkout\Component;

use Atwx\Checkout\Forms\AddressFields;
use Atwx\Checkout\Model\Address;
use Atwx\Checkout\Model\Order;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\CompositeField;
use SilverStripe\Forms\HeaderField;

/**
 * "Deliver to another address" (SeparateShipping) with the fields
 * Shipping<Field>, required only when ticked.
 */
class ShippingAddressComponent extends CheckoutComponent
{
    public const PREFIX = 'Shipping';

    protected function getFields(CheckoutContext $context): array
    {
        $member = $context->member;
        $address = $member && $member->hasMethod('ShippingAddress') ? $member->ShippingAddress() : null;
        return [
            CheckboxField::create(
                'SeparateShipping',
                _t(self::class . '.SeparateShipping', 'An eine andere Adresse liefern'),
                $address && $address->exists()
            ),
            CompositeField::create(array_merge(
                [HeaderField::create('ShippingHeader', _t(self::class . '.Heading', 'Lieferadresse'), 2)],
                AddressFields::create(static::PREFIX, $address)
            ))->setName('ShippingFields')->addExtraClass('checkout-shipping'),
        ];
    }

    protected function getRequiredFields(CheckoutContext $context, array $data): array
    {
        return !empty($data['SeparateShipping']) ? AddressFields::required(static::PREFIX) : [];
    }

    protected function validateData(array $data, CheckoutContext $context, ValidationResult $result): void
    {
        if (!empty($data['SeparateShipping'])) {
            AddressFields::validateCountry($data, static::PREFIX, $result);
        }
    }

    protected function applyData(Order $cart, array $data, CheckoutContext $context): void
    {
        if (empty($data['SeparateShipping'])) {
            $cart->ShippingAddressID = 0;
            return;
        }
        $address = Address::fromData($data, static::PREFIX);
        $address->write();
        $cart->ShippingAddressID = $address->ID;
    }
}
