<?php

namespace Atwx\Checkout\Tests\Unit;

use Atwx\Checkout\Admin\CheckoutAdmin;
use Atwx\Checkout\Model\Address;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\OrderAdjustment;
use Atwx\Checkout\Model\OrderItem;
use Atwx\Checkout\Model\Payment;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Security\Group;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;

/**
 * Shop staff (access to CheckoutAdmin, no admin) see and edit orders and
 * customer accounts, but no accounts with CMS access.
 */
class PermissionsTest extends SapphireTest
{
    protected $usesDatabase = true;

    private function memberWith(string $code, string $email): Member
    {
        $group = Group::create(['Title' => $code]);
        $group->write();
        Permission::grant($group->ID, $code);
        $member = Member::create(['Email' => $email]);
        $member->write();
        $member->Groups()->add($group);
        return $member;
    }

    private function staff(): Member
    {
        return $this->memberWith('CMS_ACCESS_' . CheckoutAdmin::class, 'staff@example.org');
    }

    public function testStaffSeeAndEditOrders(): void
    {
        $staff = $this->staff();
        $order = Order::create(['Status' => 'completed', 'OrderNumber' => 'ORD-1']);
        $order->write();

        $this->assertTrue($order->canView($staff));
        $this->assertTrue($order->canEdit($staff));
        $this->assertFalse($order->canCreate($staff));
        $this->assertFalse($order->canDelete($staff));

        foreach ([Payment::class, OrderAdjustment::class, Address::class] as $class) {
            $this->assertTrue($class::singleton()->canView($staff), $class);
            $this->assertTrue($class::singleton()->canEdit($staff), $class);
            $this->assertFalse($class::singleton()->canDelete($staff), $class);
        }
        $this->assertTrue(OrderItem::singleton()->canView($staff));
    }

    public function testOthersSeeNoOrders(): void
    {
        $editor = $this->memberWith('CMS_ACCESS_CMSMain', 'editor@example.org');
        $order = Order::create(['Status' => 'completed']);
        $order->write();
        $this->assertFalse($order->canView($editor));
        $this->assertFalse($order->canEdit($editor));
    }

    public function testStaffManageCustomersButNotStaffAccounts(): void
    {
        $staff = $this->staff();
        $customer = Member::create(['Email' => 'kunde@example.org']);
        $customer->write();
        $this->assertTrue($customer->canView($staff));
        $this->assertTrue($customer->canEdit($staff));
        $this->assertFalse($customer->canDelete($staff));

        $editor = $this->memberWith('CMS_ACCESS_CMSMain', 'editor@example.org');
        $admin = $this->memberWith('ADMIN', 'shop-admin@example.org');
        foreach ([$editor, $admin] as $account) {
            $this->assertFalse($account->canView($staff), $account->Email);
            $this->assertFalse($account->canEdit($staff), $account->Email);
        }
    }
}
