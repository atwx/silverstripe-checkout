<?php

namespace Atwx\Checkout\Page;

use Atwx\Checkout\Adjustment\WeightShippingCalculator;
use Atwx\Checkout\Model\ShippingRate;
use Atwx\Checkout\Model\ShippingZone;
use Atwx\Checkout\Service\OrderService;
use Page;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;

// Optional CMS integration, see CartPage.php.
if (!class_exists(\SilverStripe\CMS\Model\SiteTree::class) || !class_exists(\Page::class)) {
    return;
}

/**
 * The shipping costs of the shop as a page: its content, then a table per
 * shipping region (ShippingZone.enabled) with its countries and weight steps, or
 * the table without regions, read from Bestellungen › Versandkosten, so it is
 * always current. Linked from the cart as $CheckoutShippingCostsLink, e.g. for
 * the note "plus shipping" next to prices.
 *
 * Not created on dev/build; add it in the CMS.
 */
class ShippingCostsPage extends Page
{
    private static string $table_name = 'Atwx_Checkout_ShippingCostsPage';

    private static string $singular_name = 'Shipping costs page';

    private static string $plural_name = 'Shipping costs pages';

    private static string $class_description = 'Shipping costs of the shop, as a table from Orders › Shipping costs';

    private static string $cms_icon_class = 'font-icon-p-package';

    private static array $allowed_children = [];

    /**
     * The regions that are delivered to (with weight steps), in their order; without
     * shipping regions one entry with the table and no title.
     *
     * @return ArrayList<ArrayData> Title, Countries (text), ShowCountries, Rates (MaxWeightLabel, PriceFormatted)
     */
    public function ShippingZones(): ArrayList
    {
        $zones = ArrayList::create();
        if (!ShippingZone::isEnabled()) {
            $rates = ShippingRate::get()->filter('ZoneID', 0)->sort('MaxWeight ASC');
            if ($rates->exists()) {
                $zones->push(ArrayData::create([
                    'Title' => null,
                    'Countries' => null,
                    'ShowCountries' => false,
                    'Rates' => $this->rateList($rates->toArray()),
                ]));
            }
            return $zones;
        }
        foreach (ShippingZone::get() as $zone) {
            $rates = $zone->Rates()->sort('MaxWeight ASC');
            if (!$rates->exists()) {
                continue;
            }
            $names = $zone->getCountryNames();
            $countries = implode(', ', $names);
            if ($zone->IsFallback) {
                $countries = $countries
                    ? _t(self::class . '.AndAllOthers', '{countries} and all other countries', ['countries' => $countries])
                    : _t(self::class . '.AllOthers', 'all other countries');
            }
            $zones->push(ArrayData::create([
                'Title' => $zone->Title,
                'Countries' => $countries,
                'ShowCountries' => $countries && $names !== [$zone->Title],
                'Rates' => $this->rateList($rates->toArray()),
            ]));
        }
        return $zones;
    }

    /** Whether some countries cannot be ordered to (no region with steps covers them). */
    public function HasUndeliveredCountries(): bool
    {
        if (!ShippingZone::isEnabled()) {
            return false;
        }
        $fallback = ShippingZone::get()->filter('IsFallback', true)->first();
        return !$fallback || !$fallback->Rates()->exists();
    }

    /** Goods value from which shipping is free, formatted, or null. */
    public function FreeShippingFrom(): ?string
    {
        $from = (float) WeightShippingCalculator::config()->get('free_shipping_from');
        return $from > 0 ? OrderService::formatAmount($from) : null;
    }

    /**
     * @param ShippingRate[] $rates
     */
    private function rateList(array $rates): ArrayList
    {
        return ArrayList::create(array_map(fn (ShippingRate $rate) => ArrayData::create([
            'MaxWeightLabel' => $rate->getMaxWeightLabel(),
            'PriceFormatted' => $rate->PriceFormatted(),
        ]), $rates));
    }
}
