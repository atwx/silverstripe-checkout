<?php

namespace Atwx\Checkout\Model;

use Atwx\Checkout\Service\OrderService;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Permission;

/**
 * One step of the shipping table: orders up to MaxWeight grams cost Price.
 * See WeightShippingCalculator. Edited in the CMS (Bestellungen › Versandkosten);
 * with shipping regions (ShippingZone.enabled) below their region.
 *
 * @property int   $MaxWeight grams
 * @property float $Price
 * @property int   $ZoneID
 * @method ShippingZone Zone()
 */
class ShippingRate extends DataObject
{
    private static string $table_name = 'Atwx_Checkout_ShippingRate';

    private static string $singular_name = 'Shipping rate';

    private static string $plural_name = 'Shipping rates';

    private static array $db = [
        'MaxWeight' => 'Int',
        'Price' => 'Currency',
    ];

    private static array $has_one = [
        // Empty: the table without regions
        'Zone' => ShippingZone::class,
    ];

    private static string $default_sort = 'MaxWeight ASC';

    // Labels from fieldLabels(), translatable (lang/).
    private static array $summary_fields = [
        'MaxWeightLabel',
        'PriceFormatted',
    ];

    public function fieldLabels($includerelations = true)
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['MaxWeightLabel'] = _t(self::class . '.MaxWeightLabel', 'Up to weight');
        $labels['PriceFormatted'] = $labels['Price'];
        return $labels;
    }

    public function getCMSFields()
    {
        $this->beforeUpdateCMSFields(function ($fields) {
            // Set by the region the rate is edited in
            $fields->removeByName('ZoneID');
        });
        return parent::getCMSFields();
    }

    public function getTitle(): string
    {
        return $this->getMaxWeightLabel() . ': ' . $this->PriceFormatted();
    }

    public function getMaxWeightLabel(): string
    {
        return _t(self::class . '.UpTo', 'up to {weight} g', ['weight' => number_format((int) $this->MaxWeight, 0, ',', '.')]);
    }

    public function PriceFormatted(): string
    {
        return OrderService::formatAmount((float) $this->Price);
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
