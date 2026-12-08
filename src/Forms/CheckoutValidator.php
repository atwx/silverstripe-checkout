<?php

namespace Atwx\Checkout\Forms;

use Atwx\Checkout\Component\CheckoutComponent;
use Atwx\Checkout\Component\CheckoutContext;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\Validation\RequiredFieldsValidator;

/**
 * Validator of the checkout form, the one place where a submission is
 * checked: the required fields of all components (which may depend on the
 * submission, e.g. the shipping address), then each component's own checks.
 * Runs in one pass, so all errors show at once.
 */
class CheckoutValidator extends RequiredFieldsValidator
{
    /** @var CheckoutComponent[] */
    private array $components = [];

    private ?CheckoutContext $context = null;

    /**
     * @param CheckoutComponent[] $components
     * @param string[] $required further required fields (updateCheckoutRequiredFields)
     */
    public static function forComponents(array $components, CheckoutContext $context, array $required = []): static
    {
        $static = $required;
        foreach ($components as $component) {
            $static = array_merge($static, $component->requiredFields($context));
        }
        $validator = static::create(array_values(array_unique($static)));
        $validator->components = $components;
        $validator->context = $context;
        return $validator;
    }

    public function php($data)
    {
        if ($this->context) {
            foreach ($this->components as $component) {
                foreach ($component->requiredFields($this->context, $data) as $name) {
                    $this->addRequiredField($name);
                }
            }
        }
        $valid = parent::php($data);
        if (!$this->context) {
            return $valid;
        }

        $result = ValidationResult::create();
        foreach ($this->components as $component) {
            $component->validate($data, $this->context, $result);
        }
        foreach ($result->getMessages() as $message) {
            if (!empty($message['fieldName'])) {
                $this->validationError($message['fieldName'], $message['message'], $message['messageType'] ?? 'validation');
            } else {
                $this->getResult()->addError($message['message']);
            }
            $valid = false;
        }
        return $valid;
    }
}
