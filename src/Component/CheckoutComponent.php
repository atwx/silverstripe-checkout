<?php

namespace Atwx\Checkout\Component;

use Atwx\Checkout\Model\Order;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Extensible;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\CompositeField;
use SilverStripe\Forms\FormField;
use SilverStripe\Forms\HeaderField;

/**
 * One part of the checkout: its form fields, which of them are required,
 * further checks, and what it stores on the order. The checkout form, its
 * validator and CheckoutService::placeOrder() are built from the components
 * registered in CheckoutComponents.components, so a project adds, replaces,
 * reorders or removes parts in YAML instead of rewriting the checkout.
 *
 * A component works on the submitted data with the field names it chose
 * itself (no automatic prefixes); keep them unique, e.g. by a prefix such as
 * Billing<Field>. Lifecycle of a submission:
 *
 *   1. requiredFields() and validate()  – in the form validator, all errors at once
 *   2. apply()     – inside the database transaction that places the order,
 *                    before the cart becomes an order; throw a ValidationException
 *                    to refuse, everything written so far is rolled back
 *   3. onPlaced()  – after the order is placed, before the payment starts
 *
 * Every step has an extension hook (updateFields, updateRequiredFields,
 * updateValidation, onApply, onAfterPlaced), so a project can also adjust a
 * module component with an Extension instead of a subclass.
 */
abstract class CheckoutComponent
{
    use Injectable;
    use Configurable;
    use Extensible;

    private string $key = '';

    public function setKey(string $key): static
    {
        $this->key = $key;
        return $this;
    }

    /** Name of the component in CheckoutComponents.components, e.g. "billing". */
    public function getKey(): string
    {
        return $this->key;
    }

    /** Whether the component takes part in this checkout, e.g. only for guests. */
    public function isActive(CheckoutContext $context): bool
    {
        return true;
    }

    /** Heading above the component's fields, or null. */
    public function getHeading(CheckoutContext $context): ?string
    {
        return null;
    }

    /**
     * @return FormField[]
     */
    abstract protected function getFields(CheckoutContext $context): array;

    /**
     * Names of the fields that must not be empty. $data is the submission
     * (empty while the form is built), so the list may depend on it, e.g. the
     * shipping address only when "deliver elsewhere" is ticked.
     *
     * @return string[]
     */
    protected function getRequiredFields(CheckoutContext $context, array $data): array
    {
        return [];
    }

    /** Checks beyond required fields; add field errors to $result. */
    protected function validateData(array $data, CheckoutContext $context, ValidationResult $result): void
    {
    }

    /** Store the submission on the cart (written by the caller). */
    protected function applyData(Order $cart, array $data, CheckoutContext $context): void
    {
    }

    /** After the order is placed, e.g. log in a new customer. */
    protected function afterPlaced(Order $order, array $data, CheckoutContext $context): void
    {
    }

    /** Submitted values kept in the session to refill the form after an error. */
    public function filterSessionData(array $data): array
    {
        return $data;
    }

    /**
     * The component's fields in one group, with its heading. The group is
     * named "<Key>Component" and has the classes checkout-component and
     * checkout-component--<key>.
     */
    public function formFields(CheckoutContext $context): ?CompositeField
    {
        $fields = $this->getFields($context);
        $this->extend('updateFields', $fields, $context);
        if (!$fields) {
            return null;
        }
        $heading = $this->getHeading($context);
        if ($heading) {
            array_unshift($fields, HeaderField::create(ucfirst($this->key) . 'Header', $heading, 2));
        }
        return CompositeField::create($fields)
            ->setName(ucfirst($this->key) . 'Component')
            ->addExtraClass('checkout-component checkout-component--' . $this->key);
    }

    /** @return string[] */
    public function requiredFields(CheckoutContext $context, array $data = []): array
    {
        $required = $this->getRequiredFields($context, $data);
        $this->extend('updateRequiredFields', $required, $context, $data);
        return array_values(array_unique($required));
    }

    public function validate(array $data, CheckoutContext $context, ValidationResult $result): void
    {
        $this->validateData($data, $context, $result);
        $this->extend('updateValidation', $data, $context, $result);
    }

    public function apply(Order $cart, array $data, CheckoutContext $context): void
    {
        $this->applyData($cart, $data, $context);
        $this->extend('onApply', $cart, $data, $context);
    }

    public function onPlaced(Order $order, array $data, CheckoutContext $context): void
    {
        $this->afterPlaced($order, $data, $context);
        $this->extend('onAfterPlaced', $order, $data, $context);
    }

    protected static function value(array $data, string $name): string
    {
        $value = $data[$name] ?? '';
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
