<?php

namespace Atwx\Checkout\Forms;

use Atwx\Checkout\Model\Address;
use SilverStripe\Forms\Validation\RequiredFieldsValidator;
use SilverStripe\Security\Member;

/**
 * Validator of the checkout form: the required fields, plus the shipping
 * address (required only when "deliver elsewhere" is ticked), the password
 * and a free e-mail address when an account is to be created, and the allowed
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

        if (!empty($data['CreateAccount']) && $this->form->Fields()->dataFieldByName('Password')) {
            $password = $data['Password'] ?? '';
            if (is_array($password)) {
                $password = $password['_Password'] ?? '';
            }
            if ((string) $password === '') {
                $this->validationError('Password', _t(self::class . '.PasswordRequired', 'Bitte wählen Sie ein Passwort für Ihr Kundenkonto.'), 'required');
                $valid = false;
            }
            $email = trim((string) ($data['Email'] ?? ''));
            if ($email !== '' && Member::get()->filter('Email', $email)->exists()) {
                $this->validationError('Email', _t(
                    self::class . '.EmailTaken',
                    'Mit dieser E-Mail-Adresse gibt es schon ein Kundenkonto. Bitte melden Sie sich an oder bestellen Sie ohne Kundenkonto.'
                ));
                $valid = false;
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
