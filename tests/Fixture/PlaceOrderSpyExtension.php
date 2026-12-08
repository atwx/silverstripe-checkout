<?php

namespace Atwx\Checkout\Tests\Fixture;

use Atwx\Checkout\Component\CheckoutContext;
use Atwx\Checkout\Model\Order;
use SilverStripe\Core\Extension;
use SilverStripe\Dev\TestOnly;

/** Records the CheckoutService placement hooks. */
class PlaceOrderSpyExtension extends Extension implements TestOnly
{
    public static array $calls = [];

    public function onBeforePlaceOrder(Order $cart, array $data, CheckoutContext $context): void
    {
        self::$calls[] = ['before', $cart->Status];
    }

    public function onAfterPlaceOrder(Order $order, array $data, CheckoutContext $context): void
    {
        self::$calls[] = ['after', $order->Status, $order->OrderNumber];
    }
}
