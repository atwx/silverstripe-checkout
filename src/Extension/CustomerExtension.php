<?php

namespace Atwx\Checkout\Extension;

use Atwx\Checkout\Admin\CheckoutAdmin;
use Atwx\Checkout\Model\Address;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Service\CustomerService;
use SilverStripe\Core\Extension;
use SilverStripe\ORM\DataList;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;

/**
 * Shop data on members: the addresses the customer keeps in the account
 * (prefilled in the checkout) and their orders. Shop staff (access to
 * CheckoutAdmin) may see and edit customer accounts, but never an account with
 * CMS access: staff and admins stay with the security section.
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

    public function canView($member = null): ?bool
    {
        return $this->isManagedByShopStaff($member) ? true : null;
    }

    public function canEdit($member = null): ?bool
    {
        return $this->isManagedByShopStaff($member) ? true : null;
    }

    /** A customer account without CMS access, and the given member may manage the shop. */
    private function isManagedByShopStaff($member): bool
    {
        $owner = $this->getOwner();
        return $owner->exists()
            && CheckoutAdmin::canManage($member)
            && !Permission::checkMember($owner, 'CMS_ACCESS');
    }
}
