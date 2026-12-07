<?php

namespace Atwx\Checkout\Extension;

use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Service\CustomerService;
use SilverStripe\Core\Extension;

/**
 * After a member's first order, its addresses become the member's addresses.
 *
 * @extends Extension<Order&static>
 */
class CustomerOrderExtension extends Extension
{
    public function onOrderPlaced(): void
    {
        CustomerService::singleton()->rememberAddresses($this->getOwner());
    }
}
