<?php

namespace Atwx\Checkout\Model;

use Atwx\Checkout\Service\OrderService;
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
