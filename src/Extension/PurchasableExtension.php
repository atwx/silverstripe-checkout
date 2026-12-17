<?php

namespace Atwx\Checkout\Extension;

use Atwx\Checkout\Control\CartController;
use Atwx\Checkout\Service\CartService;
use Atwx\Checkout\Service\OrderService;
use SilverStripe\Assets\Image;
use SilverStripe\Core\Extension;
use SilverStripe\ORM\DataObject;
use SilverStripe\Model\ArrayData;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

/**
 * The seam between the module and an app's "products". Attach to any app
 * DataObject to make it purchasable — the module never defines a Product class.
 *
 *   App\VideoProduct:
 *     extensions:
 *       - Atwx\Checkout\Extension\PurchasableExtension
 *
 * @property float $Price
 * @property float $RegularPrice
 * @property bool  $IsActive
 * @extends Extension<DataObject&static>
 */
class PurchasableExtension extends Extension
{
    private static array $db = [
        'Price' => 'Currency',
        // Former price, shown struck through when higher than Price (special offers).
        'RegularPrice' => 'Currency',
        'IsActive' => 'Boolean(1)',
    ];

    private static array $defaults = [
        'IsActive' => true,
    ];

    /** Localised price in the checkout currency, e.g. "25,00 €". */
    public function PriceFormatted(): string
    {
        return OrderService::formatAmount((float) $this->getOwner()->Price);
    }

    /** Whether a higher former price is set (show it struck through). */
    public function HasReducedPrice(): bool
    {
        return (float) $this->getOwner()->RegularPrice > (float) $this->getOwner()->Price;
    }

    public function RegularPriceFormatted(): string
    {
        return OrderService::formatAmount((float) $this->getOwner()->RegularPrice);
    }

    /**
     * The price for templates, with the former price struck through on special
     * offers: $PriceTag. Markup: Atwx/Checkout/Includes/PriceTag.
     */
    public function PriceTag(): DBHTMLText
    {
        return $this->getOwner()->renderWith('Atwx/Checkout/Includes/PriceTag');
    }

    public function updateCMSFields(\SilverStripe\Forms\FieldList $fields): void
    {
        $fields->dataFieldByName('Price')?->setTitle(_t(self::class . '.Price', 'Price'));
        $fields->dataFieldByName('RegularPrice')
            ?->setTitle(_t(self::class . '.RegularPrice', 'Former price'))
            ->setDescription(_t(
                self::class . '.RegularPriceDescription',
                'Optional. If it is higher than the price, it is shown crossed out next to it.'
            ));
        $fields->dataFieldByName('IsActive')?->setTitle(_t(self::class . '.IsActive', 'Can be ordered'));
    }

    /**
     * Whether the current member may purchase this item. Defaults to IsActive;
     * apps can veto via the updateCanPurchase extension hook:
     *
     *   public function updateCanPurchase(bool &$can, ?Member $member): void
     *
     * (The hook is named updateCanPurchase, not canPurchase, because PHP method
     * names are case-insensitive and canPurchase would collide with this method.)
     */
    public function CanPurchase(?Member $member = null): bool
    {
        $can = (bool) $this->getOwner()->IsActive;
        $this->getOwner()->extend('updateCanPurchase', $can, $member);
        return $can;
    }

    /**
     * Shipping weight in grams, for WeightShippingCalculator. Read from the
     * field named by the purchasable's config checkout_weight_field (default
     * 'Weight'; 0 if there is no such field), e.g.
     *
     *   App\Shop\Product:
     *     checkout_weight_field: WeightGrams
     *
     * Change it with updatePurchasableWeight(int &$weight), e.g. 0 for downloads.
     */
    public function getPurchasableWeight(): int
    {
        $owner = $this->getOwner();
        $field = $owner->config()->get('checkout_weight_field') ?: 'Weight';
        $weight = $owner->hasField($field) ? (int) $owner->getField($field) : 0;
        $owner->extend('updatePurchasableWeight', $weight);
        return $weight;
    }

    /** Title used for order line item snapshots. */
    public function getPurchasableTitle(): string
    {
        return (string) $this->getOwner()->getTitle();
    }

    /**
     * Plain HTML form that posts to the cart (works without JavaScript; the
     * cart script submits it in the background and opens the cart drawer).
     * Override the markup in your theme: Atwx/Checkout/Includes/AddToCartForm.ss
     *
     *   $AddToCartForm          button only
     *   $AddToCartForm(1)       with a quantity field
     */
    public function AddToCartForm($withQuantity = false): DBHTMLText
    {
        $owner = $this->getOwner();
        return ArrayData::create([
            'Purchasable' => $owner,
            'Action' => CartController::singleton()->Link('add'),
            'PurchasableClass' => $owner->ClassName,
            'PurchasableID' => $owner->ID,
            'WithQuantity' => (bool) $withQuantity,
            'MaxQuantity' => max(1, CartService::singleton()->maxQuantityFor($owner)),
            'CanPurchase' => $this->CanPurchase(Security::getCurrentUser()),
            'SoldOut' => $owner->hasMethod('isSoldOut') && $owner->isSoldOut(),
        ])->renderWith('Atwx/Checkout/Includes/AddToCartForm');
    }

    /**
     * Image shown for this purchasable in the cart. Defaults to a has_one
     * called Image; implement updateCartImage(&$image) to use something else.
     */
    public function CartImage(): ?Image
    {
        $owner = $this->getOwner();
        $image = null;
        if ($owner->hasMethod('Image') || $owner->getSchema()->hasOneComponent($owner::class, 'Image')) {
            $candidate = $owner->Image();
            $image = $candidate instanceof Image && $candidate->exists() ? $candidate : null;
        }
        $owner->extend('updateCartImage', $image);
        return $image;
    }
}
