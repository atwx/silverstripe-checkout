<?php

namespace Atwx\Checkout\Model;

use Atwx\Checkout\Service\OrderService;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Permission;

/**
 * One step of the shipping table: orders up to MaxWeight grams cost Price.
 * See WeightShippingCalculator. Edited in the CMS (Bestellungen › Versandkosten).
 *
 * @property int   $MaxWeight grams
 * @property float $Price
 */
class ShippingRate extends DataObject
{
    private static string $table_name = 'Atwx_Checkout_ShippingRate';

    private static string $singular_name = 'Versandstaffel';

    private static string $plural_name = 'Versandkosten';

    private static array $db = [
        'MaxWeight' => 'Int',
        'Price' => 'Currency',
    ];

    private static string $default_sort = 'MaxWeight ASC';

    private static array $summary_fields = [
        'MaxWeightLabel' => 'Bis Gewicht',
        'PriceFormatted' => 'Versandkosten',
    ];

    private static array $field_labels = [
        'MaxWeight' => 'Bis Gewicht (Gramm)',
        'Price' => 'Versandkosten',
    ];

    public function getTitle(): string
    {
        return $this->getMaxWeightLabel() . ': ' . $this->PriceFormatted();
    }

    public function getMaxWeightLabel(): string
    {
        return _t(self::class . '.UpTo', 'bis {weight} g', ['weight' => number_format((int) $this->MaxWeight, 0, ',', '.')]);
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
