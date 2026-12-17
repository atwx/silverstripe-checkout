<?php

namespace Atwx\Checkout\Tests\Unit;

use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\Withdrawal;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\SearchableDropdownField;

/**
 * Staff assign the order by hand to a withdrawal that was not matched; once
 * assigned it is read-only.
 */
class WithdrawalOrderAssignTest extends SapphireTest
{
    protected $usesDatabase = true;

    private function order(string $status = 'completed'): Order
    {
        $order = Order::create([
            'Status' => $status,
            'OrderNumber' => $status === Order::STATUS_CART ? null : 'ORD-2026-00002',
            'CustomerEmail' => 'erika@example.org',
        ]);
        $order->write();
        return $order;
    }

    private function withdrawal(int $orderID = 0): Withdrawal
    {
        $withdrawal = Withdrawal::create([
            'Name' => 'Erika Muster',
            'Email' => 'other@example.org',
            'OrderNumber' => 'ORD-2026-00002',
            'OrderID' => $orderID,
        ]);
        $withdrawal->write();
        return $withdrawal;
    }

    public function testOrderCanBeAssignedWhileNoneIs(): void
    {
        $order = $this->order();
        $withdrawal = $this->withdrawal();

        $field = $withdrawal->getCMSFields()->dataFieldByName('OrderID');
        $this->assertInstanceOf(SearchableDropdownField::class, $field);
        $this->assertStringContainsString('erika@example.org', (string) $field->getDescription());
        $this->assertStringContainsString('other@example.org', (string) $field->getDescription());

        $withdrawal->OrderID = $order->ID;
        $withdrawal->write();
        $this->assertSame($order->ID, (int) Withdrawal::get()->byID($withdrawal->ID)->OrderID);
    }

    public function testAssignedOrderIsReadonly(): void
    {
        $withdrawal = $this->withdrawal($this->order()->ID);
        $field = $withdrawal->getCMSFields()->dataFieldByName('OrderID');
        $this->assertTrue($field->isReadonly());
        $this->assertNotInstanceOf(SearchableDropdownField::class, $field);
    }

    public function testCartCannotBeAssigned(): void
    {
        $cart = $this->order(Order::STATUS_CART);
        $withdrawal = $this->withdrawal();
        $withdrawal->OrderID = $cart->ID;
        $this->assertFalse($withdrawal->validate()->isValid());
    }

    public function testHintWithoutMatchingNumber(): void
    {
        $withdrawal = $this->withdrawal();
        $description = (string) $withdrawal->getCMSFields()->dataFieldByName('OrderID')->getDescription();
        $this->assertStringContainsString(_t(Withdrawal::class . '.OrderNotFound', 'There is no order with the stated number.'), $description);
    }
}
