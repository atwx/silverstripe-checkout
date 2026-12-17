<?php

namespace Atwx\Checkout\Model;

use Atwx\Checkout\Admin\CheckoutAdmin;
use Locale;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\i18n\i18n;

/**
 * A postal address. Orders keep their own copies (billing, shipping), so later
 * changes to a customer's address book do not alter placed orders.
 *
 * @property string $Company
 * @property string $FirstName
 * @property string $Surname
 * @property string $Street
 * @property string $AddressLine2
 * @property string $PostalCode
 * @property string $City
 * @property string $Country  ISO 3166-1 alpha-2
 */
class Address extends DataObject
{
    private static string $table_name = 'Atwx_Checkout_Address';

    private static array $db = [
        'Company' => 'Varchar(255)',
        'FirstName' => 'Varchar(255)',
        'Surname' => 'Varchar(255)',
        'Street' => 'Varchar(255)',
        'AddressLine2' => 'Varchar(255)',
        'PostalCode' => 'Varchar(16)',
        'City' => 'Varchar(255)',
        'Country' => 'Varchar(2)',
    ];

    /** Countries offered in the checkout (ISO codes). One entry hides the country field. */
    private static array $allowed_countries = ['DE'];

    private static string $default_country = 'DE';

    /** Fields as used in forms (prefix + name), in display order. */
    public const FORM_FIELDS = ['Company', 'FirstName', 'Surname', 'Street', 'AddressLine2', 'PostalCode', 'City', 'Country'];

    public const REQUIRED_FIELDS = ['FirstName', 'Surname', 'Street', 'PostalCode', 'City', 'Country'];

    private static array $summary_fields = [
        'Name',
        'Street',
        'PostalCode',
        'City',
    ];

    /** Build an (unsaved) address from submitted data, e.g. 'BillingFirstName' for prefix 'Billing'. */
    public function fieldLabels($includerelations = true)
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Name'] = _t(self::class . '.Name', 'Name');
        return $labels;
    }

    public static function fromData(array $data, string $prefix = ''): static
    {
        $address = static::create();
        foreach (self::FORM_FIELDS as $field) {
            $address->$field = trim((string) ($data[$prefix . $field] ?? ''));
        }
        if (!$address->Country) {
            $address->Country = (string) static::config()->get('default_country');
        }
        return $address;
    }

    /**
     * @return array<string, string> ISO code => country name in the current locale
     */
    public static function countryOptions(): array
    {
        $options = [];
        foreach ((array) static::config()->get('allowed_countries') as $code) {
            $options[$code] = static::countryName($code);
        }
        return $options;
    }

    public static function countryName(?string $code): string
    {
        if (!$code) {
            return '';
        }
        $name = class_exists(Locale::class) ? Locale::getDisplayRegion('-' . $code, i18n::get_locale()) : '';
        return $name ?: $code;
    }

    public function getName(): string
    {
        return trim($this->FirstName . ' ' . $this->Surname);
    }

    public function getTitle(): string
    {
        return $this->getName() ?: ('Address #' . $this->ID);
    }

    public function getCountryName(): string
    {
        return static::countryName($this->Country);
    }

    /**
     * Address lines for display. The country is left out when only one country
     * is allowed (domestic shops).
     *
     * @return string[]
     */
    public function getLines(): array
    {
        $lines = [
            $this->Company,
            $this->getName(),
            $this->Street,
            $this->AddressLine2,
            trim($this->PostalCode . ' ' . $this->City),
        ];
        if (count((array) static::config()->get('allowed_countries')) > 1) {
            $lines[] = $this->getCountryName();
        }
        return array_values(array_filter(array_map(fn ($line) => trim((string) $line), $lines), 'strlen'));
    }

    public function toText(): string
    {
        return implode("\n", $this->getLines());
    }

    /** Address as HTML lines (escaped), for templates: $BillingAddress.Formatted */
    public function Formatted(): DBHTMLText
    {
        $html = implode('<br>', array_map(fn ($line) => htmlspecialchars($line, ENT_QUOTES), $this->getLines()));
        return DBField::create_field('HTMLFragment', $html);
    }

    /** Shop staff (access to CheckoutAdmin) see and edit it; adding and deleting stays with admins. */
    public function canView($member = null)
    {
        return CheckoutAdmin::canManage($member) || parent::canView($member);
    }

    public function canEdit($member = null)
    {
        return CheckoutAdmin::canManage($member) || parent::canEdit($member);
    }
}
