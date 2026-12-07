<?php

namespace Atwx\Checkout\Forms;

use Atwx\Checkout\Model\Address;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FormField;
use SilverStripe\Forms\HiddenField;
use SilverStripe\Forms\TextField;

/**
 * Form fields for an address, named <prefix><Field> (e.g. BillingCity), as
 * used by the checkout and the customer account. Address::fromData() reads them.
 */
class AddressFields
{
    /**
     * @param array<string, mixed>|Address|null $values field => value
     * @return FormField[]
     */
    public static function create(string $prefix, array|Address|null $values = null): array
    {
        $labels = [
            'Company' => _t(self::class . '.Company', 'Firma / Institution (optional)'),
            'FirstName' => _t(self::class . '.FirstName', 'Vorname'),
            'Surname' => _t(self::class . '.Surname', 'Nachname'),
            'Street' => _t(self::class . '.Street', 'Straße und Hausnummer'),
            'AddressLine2' => _t(self::class . '.AddressLine2', 'Adresszusatz (optional)'),
            'PostalCode' => _t(self::class . '.PostalCode', 'PLZ'),
            'City' => _t(self::class . '.City', 'Ort'),
            'Country' => _t(self::class . '.Country', 'Land'),
        ];
        $value = function (string $name) use ($values) {
            if ($values instanceof Address) {
                return $values->exists() ? $values->$name : null;
            }
            return $values[$name] ?? null;
        };
        $countries = Address::countryOptions();
        $fields = [];
        foreach (Address::FORM_FIELDS as $name) {
            $fieldName = $prefix . $name;
            if ($name === 'Country') {
                $country = $value('Country') ?: Address::config()->get('default_country');
                $fields[] = count($countries) > 1
                    ? DropdownField::create($fieldName, $labels[$name], $countries, $country)
                    : HiddenField::create($fieldName, '', array_key_first($countries));
                continue;
            }
            $fields[] = TextField::create($fieldName, $labels[$name], $value($name))
                ->addExtraClass('checkout-field--' . strtolower($name));
        }
        return $fields;
    }

    /** Names of the required fields for a prefix, e.g. BillingFirstName. */
    public static function required(string $prefix): array
    {
        return array_map(fn ($name) => $prefix . $name, Address::REQUIRED_FIELDS);
    }
}
