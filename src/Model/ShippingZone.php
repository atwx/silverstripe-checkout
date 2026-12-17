<?php

namespace Atwx\Checkout\Model;

use Collator;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldConfig_RecordEditor;
use SilverStripe\Forms\ListboxField;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\DataObject;
use SilverStripe\i18n\i18n;
use SilverStripe\Security\Permission;
use Symfony\Component\Intl\Countries;

/**
 * A shipping region (e.g. Germany, EU, rest of the world) with its own weight
 * steps (ShippingRate). The country a cart is shipped to (Order::getDeliveryCountryCode())
 * decides the region: the region listing the country, else the region marked
 * "all other countries". A region without rates is not delivered to.
 *
 * Opt-in; with it, the shipping costs are edited per region in CheckoutAdmin, the
 * cart notes the shipping costs instead of adding them, and the checkout settles
 * them by the country of the delivery address:
 *
 *   Atwx\Checkout\Model\ShippingZone:
 *     enabled: true
 *
 * Offer the countries in the address forms (Address.allowed_countries), e.g. all
 * of them with ShippingZone::allCountryCodes().
 *
 * @property ?string $Title
 * @property ?string $Countries
 * @property bool $IsFallback
 * @property int $Sort
 * @method \SilverStripe\ORM\DataList|\Atwx\Checkout\Model\ShippingRate[] Rates()
 */
class ShippingZone extends DataObject
{
    private static string $table_name = 'Atwx_Checkout_ShippingZone';

    private static string $singular_name = 'Shipping region';

    private static string $plural_name = 'Shipping regions';

    /** Shipping costs by the region of the delivery country, see the class comment. */
    private static bool $enabled = false;

    private static array $db = [
        'Title' => 'Varchar(255)',
        'Countries' => 'Text',
        'IsFallback' => 'Boolean',
        'Sort' => 'Int',
    ];

    private static array $has_many = [
        'Rates' => ShippingRate::class . '.Zone',
    ];

    private static array $cascade_deletes = ['Rates'];

    private static string $default_sort = 'Sort ASC, ID ASC';

    // Labels from fieldLabels(), translatable (lang/).
    private static array $summary_fields = [
        'Title',
        'CountriesSummary',
        'RatesSummary',
    ];

    /** @var array<string, ?ShippingZone> ISO code => region, per request (not config: protected) */
    protected static array $byCountry = [];

    public static function isEnabled(): bool
    {
        return (bool) static::config()->get('enabled');
    }

    /** Forget the regions looked up per country (after changes, and in tests). */
    public static function reset(): void
    {
        self::$byCountry = [];
    }

    public function fieldLabels($includerelations = true)
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Title'] = _t(self::class . '.db_Title', 'Name');
        $labels['CountriesSummary'] = $labels['Countries'];
        $labels['RatesSummary'] = _t(self::class . '.RatesSummary', 'Shipping costs');
        $labels['Rates'] = _t(self::class . '.has_many_Rates', 'Shipping costs by weight');
        $labels['IsFallback'] = _t(self::class . '.db_IsFallback', 'All other countries');
        return $labels;
    }

    /** The region a country is delivered to, or null if no region covers it. */
    public static function forCountry(?string $code): ?self
    {
        $code = strtoupper((string) $code);
        if (!array_key_exists($code, self::$byCountry)) {
            $zones = static::get()->toArray();
            $match = null;
            foreach ($zones as $zone) {
                if (in_array($code, $zone->getCountryCodes(), true)) {
                    $match = $zone;
                    break;
                }
            }
            if (!$match) {
                foreach ($zones as $zone) {
                    if ($zone->IsFallback) {
                        $match = $zone;
                        break;
                    }
                }
            }
            self::$byCountry[$code] = $match;
        }
        return self::$byCountry[$code];
    }

    /**
     * Countries that can be delivered to (their region has rates), in the order
     * of Address.allowed_countries.
     *
     * @return array<string, string> ISO code => name
     */
    public static function deliverableCountries(): array
    {
        $options = [];
        $hasRates = [];
        foreach (array_keys(Address::countryOptions()) as $code) {
            $zone = static::forCountry($code);
            if ($zone && ($hasRates[$zone->ID] ??= $zone->Rates()->exists())) {
                $options[$code] = Address::countryName($code);
            }
        }
        return $options;
    }

    /**
     * All countries, the default country (Address.default_country) first, then by
     * name in $locale, e.g. for Address.allowed_countries.
     *
     * @return string[] ISO codes
     */
    public static function allCountryCodes(string $locale = 'de'): array
    {
        $codes = array_keys(Countries::getNames($locale));
        $first = (string) Address::config()->get('default_country');
        return array_values(array_unique(array_merge($first ? [$first] : [], $codes)));
    }

    /** @return string[] ISO codes */
    public function getCountryCodes(): array
    {
        $value = (string) $this->Countries;
        $codes = str_starts_with($value, '[') ? (array) json_decode($value, true) : preg_split('/[\s,;]+/', $value);
        return array_values(array_filter(array_map(fn ($code) => strtoupper(trim((string) $code)), $codes)));
    }

    /** The cheapest step covering the weight; heavier parcels pay the highest step. */
    public function rateFor(int $weight): ?ShippingRate
    {
        /** @var ?ShippingRate */
        return $this->Rates()->filter('MaxWeight:GreaterThanOrEqual', $weight)->sort('MaxWeight ASC')->first()
            ?: $this->Rates()->sort('MaxWeight DESC')->first();
    }

    public function getCountriesSummary(): string
    {
        $names = $this->getCountryNames();
        $text = count($names) > 3
            ? _t(self::class . '.CountriesMore', '{countries} and {count} more', [
                'countries' => implode(', ', array_slice($names, 0, 3)),
                'count' => count($names) - 3,
            ])
            : implode(', ', $names);
        if ($this->IsFallback) {
            $others = _t(self::class . '.AllOthers', 'all other countries');
            $text = $text ? $text . ', ' . $others : $others;
        }
        return $text ?: _t(self::class . '.NoCountries', '(no countries)');
    }

    /** @return string[] names of the listed countries, sorted for the current locale */
    public function getCountryNames(): array
    {
        $names = array_map([Address::class, 'countryName'], $this->getCountryCodes());
        if (class_exists(Collator::class)) {
            (new Collator(i18n::get_locale()))->sort($names);
        }
        return $names;
    }

    public function getRatesSummary(): string
    {
        $rates = array_map(fn ($rate) => $rate->getTitle(), $this->Rates()->sort('MaxWeight ASC')->toArray());
        return $rates ? implode(' · ', $rates) : _t(self::class . '.NoRates', 'none – not delivered to');
    }

    public function getCMSFields(): FieldList
    {
        $fields = FieldList::create(
            TextField::create('Title', $this->fieldLabel('Title')),
            ListboxField::create(
                'Countries',
                $this->fieldLabel('Countries'),
                array_combine(
                    static::allCountryCodes(),
                    array_map([Address::class, 'countryName'], static::allCountryCodes())
                )
            )->setDescription(_t(self::class . '.CountriesDescription', 'A country belongs to one region at most.')),
            CheckboxField::create('IsFallback', $this->fieldLabel('IsFallback'))
                ->setDescription(_t(
                    self::class . '.IsFallbackDescription',
                    'This region applies to every country not assigned to another region (e.g. "rest of the world").'
                ))
        );
        if ($this->isInDB()) {
            $fields->push(GridField::create(
                'Rates',
                $this->fieldLabel('Rates'),
                $this->Rates(),
                GridFieldConfig_RecordEditor::create()
            )->setDescription(_t(
                self::class . '.RatesDescription',
                'Every order costs the smallest step whose weight is enough; heavier parcels the highest step. Without steps this region is not delivered to.'
            )));
        } else {
            $fields->push(LiteralField::create('RatesHint', sprintf(
                '<p class="message notice">%s</p>',
                htmlspecialchars(_t(self::class . '.RatesAfterSave', 'The shipping costs by weight can be entered after saving for the first time.'))
            )));
        }
        $this->extend('updateCMSFields', $fields);
        return $fields;
    }

    public function validate(): ValidationResult
    {
        $result = parent::validate();
        if (!trim((string) $this->Title)) {
            $result->addFieldError('Title', _t(self::class . '.TitleRequired', 'Please enter a name.'));
        }
        $others = static::get()->exclude('ID', (int) $this->ID);
        $own = $this->getCountryCodes();
        foreach ($others as $other) {
            $both = array_intersect($own, $other->getCountryCodes());
            if ($both) {
                $result->addFieldError('Countries', _t(
                    self::class . '.CountryTaken',
                    '{countries} already belongs to the region "{region}".',
                    ['countries' => implode(', ', array_map([Address::class, 'countryName'], $both)), 'region' => $other->Title]
                ));
            }
            if ($this->IsFallback && $other->IsFallback) {
                $result->addFieldError('IsFallback', _t(
                    self::class . '.FallbackTaken',
                    '"{region}" already applies to all other countries.',
                    ['region' => $other->Title]
                ));
            }
        }
        return $result;
    }

    protected function onBeforeWrite()
    {
        parent::onBeforeWrite();
        if (!$this->Sort) {
            $this->Sort = (int) static::get()->max('Sort') + 1;
        }
    }

    protected function onAfterWrite()
    {
        parent::onAfterWrite();
        self::$byCountry = [];
    }

    protected function onAfterDelete()
    {
        parent::onAfterDelete();
        self::$byCountry = [];
    }

    public function canView($member = null)
    {
        return Permission::check('CMS_ACCESS_Atwx\Checkout\Admin\CheckoutAdmin', 'any', $member);
    }

    public function canEdit($member = null)
    {
        return $this->canView($member);
    }

    public function canCreate($member = null, $context = [])
    {
        return $this->canView($member);
    }

    public function canDelete($member = null)
    {
        return $this->canView($member);
    }
}
