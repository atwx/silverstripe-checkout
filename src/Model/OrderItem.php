<?php

namespace Atwx\Checkout\Model;

use Atwx\Checkout\Admin\CheckoutAdmin;
use Atwx\Checkout\Service\OrderService;
use Atwx\Checkout\Service\StockService;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\FieldList;
use SilverStripe\Security\Permission;
use SilverStripe\ORM\DataObject;

/**
 * Frozen snapshot of a purchasable at the time of purchase. The Purchasable
 * relation is polymorphic and may point at any app DataObject (or be cleared
 * later) — Title and Price are snapshotted so orders stay historically correct.
 *
 * @property int    $Quantity
 * @property float  $PriceSnapshot
 * @property string $TitleSnapshot
 * @property int    $OrderID
 * @property int    $PurchasableID
 * @property string $PurchasableClass
 * @property int    $CancelledQuantity copies cancelled on a withdrawal (Withdrawal.item_cancellation)
 * @property int    $RestockedQuantity of those, back in stock (StockService::syncCancelled())
 * @method Order Order()
 * @method DataObject Purchasable()
 */
class OrderItem extends DataObject
{
    private static string $table_name = 'Atwx_Checkout_OrderItem';

    private static array $db = [
        'Quantity' => 'Int',
        'PriceSnapshot' => 'Currency',
        'TitleSnapshot' => 'Varchar(255)',
        // Item cancellation on a withdrawal (Withdrawal.item_cancellation); total and invoice stay.
        'CancelledQuantity' => 'Int',
        'RestockedQuantity' => 'Int',
    ];

    private static array $has_one = [
        'Order' => Order::class,
        'Purchasable' => DataObject::class, // polymorphic
    ];

    private static array $defaults = [
        'Quantity' => 1,
    ];

    private static array $summary_fields = [
        'TitleSnapshot',
        'Quantity',
        'PriceFormatted',
    ];

    public function fieldLabels($includerelations = true)
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['PriceFormatted'] = $labels['PriceSnapshot'];
        return $labels;
    }

    /** With item cancellation: the cancelled copies after the ordered ones. */
    public function summaryFields()
    {
        $fields = parent::summaryFields();
        if (!Withdrawal::itemCancellationEnabled()) {
            return $fields;
        }
        $columns = [];
        foreach ($fields as $name => $label) {
            $columns[$name] = $label;
            if ($name === 'Quantity') {
                $columns['CancelledQuantity'] = $this->fieldLabel('CancelledQuantity');
            }
        }
        return $columns;
    }

    public function getCMSFields(): FieldList
    {
        $this->beforeUpdateCMSFields(function (FieldList $fields) {
            // Bookkeeping of StockService, not for editing.
            $fields->removeByName('RestockedQuantity');
            if (!Withdrawal::itemCancellationEnabled()) {
                $fields->removeByName('CancelledQuantity');
            }
        });
        return parent::getCMSFields();
    }

    public function validate(): ValidationResult
    {
        $result = parent::validate();
        $cancelled = (int) $this->CancelledQuantity;
        if ($cancelled < 0 || $cancelled > (int) $this->Quantity) {
            $result->addFieldError('CancelledQuantity', _t(
                self::class . '.CancelledQuantityRange',
                '"{title}": the cancelled quantity must be a number from 0 to {count}.',
                ['title' => $this->TitleSnapshot, 'count' => (int) $this->Quantity]
            ));
        }
        return $result;
    }

    protected function onAfterWrite()
    {
        parent::onAfterWrite();
        if (Withdrawal::itemCancellationEnabled()) {
            StockService::singleton()->syncCancelled($this);
        }
    }

    /** Shop staff (access to CheckoutAdmin) see the items of the orders. */
    public function canView($member = null)
    {
        return CheckoutAdmin::canManage($member) || parent::canView($member);
    }

    /** With item cancellation, whoever handles the withdrawals may record cancelled copies. */
    public function canEdit($member = null)
    {
        if (Withdrawal::itemCancellationEnabled()
            && Permission::check('CMS_ACCESS_' . CheckoutAdmin::class, 'any', $member)
        ) {
            return true;
        }
        return parent::canEdit($member);
    }

    public function getTitle(): string
    {
        return $this->TitleSnapshot;
    }

    /** Line total = quantity × unit price. */
    public function getSubtotal(): float
    {
        return (float) $this->PriceSnapshot * (int) $this->Quantity;
    }

    public function PriceFormatted(): string
    {
        return OrderService::formatAmount((float) $this->PriceSnapshot, $this->Order()->Currency ?: null);
    }

    public function SubtotalFormatted(): string
    {
        return OrderService::formatAmount($this->getSubtotal(), $this->Order()->Currency ?: null);
    }

    /** The live purchasable, or null if it no longer exists. */
    public function getLivePurchasable(): ?DataObject
    {
        if (!$this->PurchasableID || !$this->PurchasableClass) {
            return null;
        }
        $purchasable = $this->Purchasable();
        return $purchasable && $purchasable->exists() ? $purchasable : null;
    }

    /** Link to the purchasable's detail page, if it has one. */
    public function PurchasableLink(): ?string
    {
        $purchasable = $this->getLivePurchasable();
        return $purchasable && $purchasable->hasMethod('Link') ? $purchasable->Link() : null;
    }

    /** Highest quantity allowed for this line (stock, max_quantity), for the quantity field. */
    public function MaxQuantity(): int
    {
        $purchasable = $this->getLivePurchasable();
        $service = \Atwx\Checkout\Service\CartService::singleton();
        return $purchasable ? max(1, $service->maxQuantityFor($purchasable)) : $service->maxQuantity();
    }

    /** Weight of the line in grams (purchasable weight × quantity). */
    public function getWeight(): int
    {
        $purchasable = $this->getLivePurchasable();
        if (!$purchasable || !$purchasable->hasMethod('getPurchasableWeight')) {
            return 0;
        }
        return max(0, (int) $purchasable->getPurchasableWeight()) * (int) $this->Quantity;
    }

    /** Image of the purchasable for cart listings, see PurchasableExtension::CartImage(). */
    public function CartImage()
    {
        $purchasable = $this->getLivePurchasable();
        return $purchasable && $purchasable->hasMethod('CartImage') ? $purchasable->CartImage() : null;
    }
}
