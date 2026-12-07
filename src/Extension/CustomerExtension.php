<?php

namespace Atwx\Checkout\Extension;

use Atwx\Checkout\Model\Address;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Service\CustomerService;
use SilverStripe\Core\Extension;
use SilverStripe\ORM\DataList;
use SilverStripe\Security\Member;

/**
 * Shop data on members: the addresses the customer keeps in the account
 * (prefilled in the checkout) and their orders.
 *
 * @property int $BillingAddressID
 * @property int $ShippingAddressID
 * @method Address BillingAddress()
 * @method Address ShippingAddress()
 * @extends Extension<Member&static>
 */
class CustomerExtension extends Extension
{
    private static array $has_one = [
        'BillingAddress' => Address::class,
        'ShippingAddress' => Address::class,
    ];

    private static array $cascade_deletes = [
        'BillingAddress',
        'ShippingAddress',
    ];

    /**
     * Placed orders of this member, newest first (carts excluded).
     *
     * @return DataList<Order>
     */
    public function ShopOrders(): DataList
    {
        return Order::get()
            ->filter('MemberID', $this->getOwner()->ID)
            ->exclude('Status', Order::STATUS_CART)
            ->sort('PlacedAt', 'DESC');
    }

    /** Whether this member registered in the shop (is in the customer group). */
    public function isShopCustomer(): bool
    {
        return $this->getOwner()->inGroup(CustomerService::singleton()->customerGroup());
    }

    public function updateCMSFields(\SilverStripe\Forms\FieldList $fields): void
    {
        $fields->removeByName(['BillingAddressID', 'ShippingAddressID']);
    }
}
