<?php

namespace Atwx\Checkout\Model;

use Atwx\Checkout\Admin\CheckoutAdmin;
use Atwx\Checkout\Service\OrderService;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\ORM\DataObject;

/**
 * A line that changes an order's total besides the items: shipping, a
 * discount, a surcharge. Amount is signed (discounts are negative).
 *
 * In a cart the adjustments are recomputed on every change by the adjustment
 * calculators (CartService.adjustment_calculators); once the order is placed
 * they are frozen like the item snapshots.
 *
 * @property string $Type
 * @property string $Title
 * @property float  $Amount
 * @property string $Reference  e.g. the discount code
 * @property int    $Sort
 * @property int    $OrderID
 * @method Order Order()
 */
class OrderAdjustment extends DataObject
{
    public const TYPE_SHIPPING = 'shipping';
    public const TYPE_DISCOUNT = 'discount';

    private static string $table_name = 'Atwx_Checkout_OrderAdjustment';

    private static array $db = [
        'Type' => 'Varchar(32)',
        'Title' => 'Varchar(255)',
        'Amount' => 'Currency',
        'Reference' => 'Varchar(64)',
        'Sort' => 'Int',
    ];

    private static array $has_one = [
        'Order' => Order::class,
    ];

    private static string $default_sort = 'Sort ASC, ID ASC';

    private static array $summary_fields = [
        'Title',
        'AmountFormatted',
    ];

    public function fieldLabels($includerelations = true)
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['AmountFormatted'] = $labels['Amount'];
        $labels['TypeLabel'] = $labels['Type'];
        return $labels;
    }

    public function getTypeLabel(): string
    {
        $type = (string) $this->Type;
        return match ($type) {
            self::TYPE_SHIPPING => _t(self::class . '.Type_shipping', 'Shipping'),
            self::TYPE_DISCOUNT => _t(self::class . '.Type_discount', 'Discount'),
            default => $type,
        };
    }

    public function getCMSFields(): FieldList
    {
        $this->beforeUpdateCMSFields(function (FieldList $fields) {
            $fields->replaceField('Type', ReadonlyField::create('TypeLabel', $this->fieldLabel('Type'), $this->getTypeLabel()));
        });
        return parent::getCMSFields();
    }

    public function AmountFormatted(): string
    {
        return OrderService::formatAmount((float) $this->Amount, $this->Order()->Currency ?: null);
    }

    public function isDiscount(): bool
    {
        return $this->Type === self::TYPE_DISCOUNT;
    }

    public function isShipping(): bool
    {
        return $this->Type === self::TYPE_SHIPPING;
    }

    /** Identity for comparing recomputed adjustments with the stored ones. */
    public function signature(): string
    {
        return implode('|', [$this->Type, $this->Title, number_format((float) $this->Amount, 2, '.', ''), $this->Reference]);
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
