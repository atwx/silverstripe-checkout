<?php

namespace Atwx\Checkout\Extension;

use SilverStripe\Core\Extension;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\NumericField;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;

/**
 * Optional stock keeping for purchasables. Add it next to PurchasableExtension:
 *
 *   App\Shop\Product:
 *     extensions:
 *       - Atwx\Checkout\Extension\PurchasableExtension
 *       - Atwx\Checkout\Extension\StockExtension
 *
 * With TrackStock ticked, Stock is the number of copies on hand: it limits the
 * quantity in the cart, is reduced when an order is placed (StockService) and
 * restored when the order is cancelled. At 0 the item is sold out ("vergriffen")
 * and cannot be bought. Staff correct the number in the CMS.
 *
 * @property bool $TrackStock
 * @property int  $Stock
 * @extends Extension<DataObject&static>
 */
class StockExtension extends Extension
{
    private static array $db = [
        'TrackStock' => 'Boolean',
        'Stock' => 'Int',
    ];

    public function updateCMSFields(FieldList $fields): void
    {
        $fields->dataFieldByName('TrackStock')?->setTitle(_t(self::class . '.TrackStock', 'Bestand führen'));
        $stock = $fields->dataFieldByName('Stock');
        if ($stock) {
            $fields->replaceField('Stock', NumericField::create('Stock', _t(self::class . '.Stock', 'Bestand'))
                ->setDescription(_t(
                    self::class . '.StockDescription',
                    'Vorrätige Exemplare. Wird bei jeder Bestellung verringert und bei Stornierung wieder erhöht. Bei 0 ist der Titel vergriffen.'
                )));
        }
    }

    public function isStockTracked(): bool
    {
        return (bool) $this->getOwner()->TrackStock;
    }

    /** Copies left, or null when stock is not tracked. */
    public function getStockLeft(): ?int
    {
        return $this->isStockTracked() ? max(0, (int) $this->getOwner()->Stock) : null;
    }

    public function isSoldOut(): bool
    {
        return $this->isStockTracked() && (int) $this->getOwner()->Stock <= 0;
    }

    /** Called by PurchasableExtension::CanPurchase(). */
    public function updateCanPurchase(bool &$can, ?Member $member): void
    {
        if ($this->isSoldOut()) {
            $can = false;
        }
    }

    /** Called by CartService::maxQuantityFor(). */
    public function updateMaxQuantity(int &$max): void
    {
        if ($this->isStockTracked()) {
            $max = min($max, max(0, (int) $this->getOwner()->Stock));
        }
    }
}
