<?php

namespace Atwx\Checkout\Component;

use Atwx\Checkout\Forms\AddressFields;
use Atwx\Checkout\Model\Address;
use Atwx\Checkout\Model\Order;
use SilverStripe\Core\Validation\ValidationResult;

/**
 * Billing address, fields Billing<Field> (see Address::FORM_FIELDS);
 * prefilled from the customer account. Its name becomes the order's
 * customer name.
 */
class BillingAddressComponent extends CheckoutComponent
{
    /** Field prefix, also used by AccountComponent for the names. */
    public const PREFIX = 'Billing';

    public function getHeading(CheckoutContext $context): ?string
    {
        return _t(self::class . '.Heading', 'Rechnungsadresse');
    }

    protected function getFields(CheckoutContext $context): array
    {
        return AddressFields::create(static::PREFIX, $this->defaults($context));
    }

    protected function getRequiredFields(CheckoutContext $context, array $data): array
    {
        return AddressFields::required(static::PREFIX);
    }

    protected function validateData(array $data, CheckoutContext $context, ValidationResult $result): void
    {
        AddressFields::validateCountry($data, static::PREFIX, $result);
    }

    protected function applyData(Order $cart, array $data, CheckoutContext $context): void
    {
        $address = Address::fromData($data, static::PREFIX);
        $address->write();
        $cart->BillingAddressID = $address->ID;
        $cart->CustomerName = $address->getName();
    }

    /** The member's billing address from the account, or at least the name. */
    protected function defaults(CheckoutContext $context): array|Address|null
    {
        $member = $context->member;
        if (!$member) {
            return null;
        }
        if ($member->hasMethod('BillingAddress') && $member->BillingAddress()->exists()) {
            return $member->BillingAddress();
        }
        return ['FirstName' => $member->FirstName, 'Surname' => $member->Surname];
    }
}
