<?php

namespace Atwx\Checkout\Forms;

use Atwx\Checkout\Model\Address;
use SilverStripe\Forms\Validation\RequiredFieldsValidator;

/**
 * Validator of the checkout form: the required fields, plus the shipping
 * address (required only when "deliver elsewhere" is ticked) and the allowed
 * countries. Runs in one pass, so all errors show at once.
 */
class CheckoutValidator extends RequiredFieldsValidator
{
    public function php($data)
    {
        $valid = parent::php($data);

        if (!empty($data['SeparateShipping'])) {
            foreach (Address::REQUIRED_FIELDS as $name) {
                if (trim((string) ($data['Shipping' . $name] ?? '')) === '') {
                    $field = $this->form->Fields()->dataFieldByName('Shipping' . $name);
                    $message = _t(
                        'SilverStripe\\Forms\\Form.FIELDISREQUIRED',
                        '{name} is required',
                        ['name' => '"' . strip_tags((string) ($field?->Title() ?: $name)) . '"']
                    );
                    $this->validationError('Shipping' . $name, $message, 'required');
                    $valid = false;
                }
            }
        }

        $allowed = array_keys(Address::countryOptions());
        foreach (['Billing', 'Shipping'] as $prefix) {
            $country = (string) ($data[$prefix . 'Country'] ?? '');
            if ($country !== '' && !in_array($country, $allowed, true)) {
                $this->validationError($prefix . 'Country', _t(self::class . '.CountryNotAllowed', 'In dieses Land liefern wir nicht.'));
                $valid = false;
            }
        }

        return $valid;
    }
}
