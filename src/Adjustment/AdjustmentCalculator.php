<?php

namespace Atwx\Checkout\Adjustment;

use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\OrderAdjustment;

/**
 * Computes adjustment lines (shipping, discounts, …) for a cart. Registered in
 * CartService.adjustment_calculators and run in that order on every recalculation.
 */
interface AdjustmentCalculator
{
    /**
     * @param Order             $cart     the cart, items already refreshed
     * @param OrderAdjustment[] $previous lines of the calculators that ran before (unsaved)
     * @return OrderAdjustment[] new, unsaved lines (Type, Title, Amount, Reference)
     */
    public function calculate(Order $cart, array $previous): array;
}
