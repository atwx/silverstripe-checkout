<?php

namespace Atwx\Checkout\Adjustment;

use Atwx\Checkout\Model\Discount;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\OrderAdjustment;
use SilverStripe\Core\Injector\Injectable;

/**
 * Applies the best discount for the cart: the code the customer entered
 * (Order.DiscountCode) or a customer group discount of the cart's member,
 * whichever is higher. The discount is a percentage of the goods.
 */
class DiscountCalculator implements AdjustmentCalculator
{
    use Injectable;

    public function calculate(Order $cart, array $previous): array
    {
        $discount = static::bestDiscount($cart);
        if (!$discount) {
            return [];
        }
        $subtotal = $cart->getSubtotal();
        $amount = round($subtotal * (float) $discount->Percent / 100, 2);
        if ($amount <= 0) {
            return [];
        }
        return [OrderAdjustment::create([
            'Type' => OrderAdjustment::TYPE_DISCOUNT,
            'Title' => _t(self::class . '.Title', 'Rabatt {title} ({percent})', [
                'title' => $discount->Title,
                'percent' => $discount->getPercentLabel(),
            ]),
            'Amount' => -min($amount, $subtotal),
            'Reference' => (string) $discount->Code,
        ])];
    }

    /** The applicable discount with the highest percentage, or null. */
    public static function bestDiscount(Order $cart): ?Discount
    {
        $member = $cart->MemberID ? $cart->Member() : null;
        $candidates = Discount::automaticFor($member);
        if ($cart->DiscountCode) {
            $coded = Discount::findByCode($cart->DiscountCode);
            if ($coded && $coded->appliesTo($member)) {
                $candidates[] = $coded;
            }
        }
        usort($candidates, fn (Discount $a, Discount $b) => (float) $b->Percent <=> (float) $a->Percent);
        return $candidates[0] ?? null;
    }
}
