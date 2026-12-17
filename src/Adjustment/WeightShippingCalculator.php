<?php

namespace Atwx\Checkout\Adjustment;

use Atwx\Checkout\Model\CheckoutSettings;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\OrderAdjustment;
use Atwx\Checkout\Model\ShippingRate;
use Atwx\Checkout\Model\ShippingZone;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;

/**
 * Shipping by weight, from the ShippingRate table (edited in the CMS): the
 * cheapest step whose MaxWeight covers the cart's weight; heavier carts pay the
 * highest step. No line for carts without weight (e.g. downloads only) or when
 * no rates are set up.
 *
 * With shipping regions (ShippingZone.enabled) the steps of the region the cart
 * is shipped to; no line for a country without rates, which the checkout refuses
 * (Order::IsDeliverable()).
 *
 *   Atwx\Checkout\Adjustment\WeightShippingCalculator:
 *     free_shipping_from: 0   # goods value (after discounts) from which shipping is free; 0 = never
 *
 * Item weights come from the purchasables, see PurchasableExtension::getPurchasableWeight();
 * the weight of the packaging (CheckoutSettings.PackagingWeightGrams) is added once.
 */
class WeightShippingCalculator implements AdjustmentCalculator
{
    use Injectable;
    use Configurable;

    private static float $free_shipping_from = 0;

    /** The step for the weight: from the region of the delivery country, or from the table without regions. */
    protected function rateFor(Order $cart, int $weight): ?ShippingRate
    {
        if (ShippingZone::isEnabled()) {
            return $cart->ShippingZone()?->rateFor($weight);
        }
        $rates = ShippingRate::get()->filter('ZoneID', 0);
        return $rates->filter('MaxWeight:GreaterThanOrEqual', $weight)->sort('MaxWeight ASC')->first()
            ?: $rates->sort('MaxWeight DESC')->first();
    }

    /** Weight of the parcel in grams: the items plus the packaging; 0 without items to ship. */
    protected function shipmentWeight(Order $cart): int
    {
        $weight = $cart->getWeight();
        if ($weight <= 0) {
            return 0;
        }
        return $weight + max(0, (int) CheckoutSettings::current()->PackagingWeightGrams);
    }

    public function calculate(Order $cart, array $previous): array
    {
        $weight = $this->shipmentWeight($cart);
        if ($weight <= 0) {
            return [];
        }
        $rate = $this->rateFor($cart, $weight);
        if (!$rate) {
            return [];
        }

        $price = (float) $rate->Price;
        $freeFrom = (float) static::config()->get('free_shipping_from');
        if ($freeFrom > 0) {
            $goods = $cart->getSubtotal();
            foreach ($previous as $adjustment) {
                if ($adjustment->isDiscount()) {
                    $goods += (float) $adjustment->Amount;
                }
            }
            if ($goods >= $freeFrom) {
                $price = 0.0;
            }
        }

        return [OrderAdjustment::create([
            'Type' => OrderAdjustment::TYPE_SHIPPING,
            'Title' => ShippingZone::isEnabled()
                ? _t(self::class . '.TitleCountry', 'Versandkosten ({country})', ['country' => $cart->getDeliveryCountryName()])
                : _t(self::class . '.Title', 'Versandkosten'),
            'Amount' => $price,
        ])];
    }
}
