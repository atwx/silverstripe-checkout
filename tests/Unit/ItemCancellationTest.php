<?php

namespace Atwx\Checkout\Tests\Unit;

use Atwx\Checkout\Extension\PurchasableExtension;
use Atwx\Checkout\Extension\StockExtension;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\OrderItem;
use Atwx\Checkout\Model\Withdrawal;
use Atwx\Checkout\Service\CartService;
use Atwx\Checkout\Service\OrderService;
use Atwx\Checkout\Tests\Fixture\TestPurchasable;
use SilverStripe\Control\Session;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\GridField\GridField;

/**
 * Cancelling single items on a withdrawal (Withdrawal.item_cancellation): the
 * cancelled copies go back into stock once the withdrawal is processed, and
 * restoring or booking out the whole order leaves them out.
 */
class ItemCancellationTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected static $extra_dataobjects = [
        TestPurchasable::class,
    ];

    protected static $required_extensions = [
        TestPurchasable::class => [PurchasableExtension::class, StockExtension::class],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->logOut();
        Config::modify()->set(Withdrawal::class, 'item_cancellation', true);
        Config::modify()->set(OrderService::class, 'order_number_format', 'ORD-{year}-{seq:05}');
        Injector::inst()->registerService(CartService::create()->setSession(new Session([])), CartService::class);
    }

    private function product(int $stock): TestPurchasable
    {
        $p = TestPurchasable::create(['Title' => 'Buch', 'Price' => 10, 'TrackStock' => true, 'Stock' => $stock]);
        $p->write();
        return $p;
    }

    private function stock(TestPurchasable $p): int
    {
        return (int) TestPurchasable::get()->byID($p->ID)->Stock;
    }

    /** Placed and completed order with 3 copies (stock 10 → 7) and a withdrawal for it. */
    private function orderWithWithdrawal(TestPurchasable $p, string $items = ''): array
    {
        $cart = CartService::singleton()->add($p, 3)->Order();
        $order = OrderService::singleton()->placeCart(Order::get()->byID($cart->ID), ['Email' => 'a@example.org']);
        $order->markAsCompleted();
        $withdrawal = Withdrawal::create([
            'Name' => 'Erika Muster',
            'Email' => 'a@example.org',
            'OrderNumber' => $order->OrderNumber,
            'Items' => $items,
            'OrderID' => $order->ID,
        ]);
        $withdrawal->write();
        return [Order::get()->byID($order->ID), $withdrawal];
    }

    private function item(Order $order): OrderItem
    {
        return OrderItem::get()->filter('OrderID', $order->ID)->first();
    }

    private function cancel(Order $order, int $quantity): void
    {
        $item = $this->item($order);
        $item->CancelledQuantity = $quantity;
        $item->write();
    }

    public function testCancelledCopiesGoBackOnceProcessed(): void
    {
        $p = $this->product(10);
        [$order, $withdrawal] = $this->orderWithWithdrawal($p);
        $this->assertSame(7, $this->stock($p));

        $this->cancel($order, 2);
        $this->assertSame(7, $this->stock($p), 'not before the withdrawal is processed');

        $withdrawal->Processed = true;
        $withdrawal->write();
        $this->assertSame(9, $this->stock($p));
        $this->assertSame(2, (int) $this->item($order)->RestockedQuantity);

        $this->cancel($order, 1);
        $this->assertSame(8, $this->stock($p), 'only the difference is booked');

        $withdrawal->Processed = false;
        $withdrawal->write();
        $this->assertSame(7, $this->stock($p));
    }

    public function testCancellingAndReopeningTheOrderLeavesOutCancelledCopies(): void
    {
        $p = $this->product(10);
        [$order, $withdrawal] = $this->orderWithWithdrawal($p);
        $this->cancel($order, 1);
        $withdrawal->Processed = true;
        $withdrawal->write();
        $this->assertSame(8, $this->stock($p));

        $order = Order::get()->byID($order->ID);
        $order->ProcessingStatus = 'cancelled';
        $order->write();
        $this->assertSame(10, $this->stock($p), 'the whole order is back, the cancelled copy not twice');
        $this->assertSame(0, (int) $this->item($order)->RestockedQuantity);

        $order = Order::get()->byID($order->ID);
        $order->ProcessingStatus = 'processing';
        $order->write();
        $this->assertSame(8, $this->stock($p), 'booked out again without the cancelled copy');
        $this->assertSame(1, (int) $this->item($order)->RestockedQuantity);
    }

    public function testCancelledQuantityIsValidated(): void
    {
        $p = $this->product(10);
        [$order] = $this->orderWithWithdrawal($p);
        $item = $this->item($order);
        $item->CancelledQuantity = 4;
        $this->assertFalse($item->validate()->isValid());
        $item->CancelledQuantity = 3;
        $this->assertTrue($item->validate()->isValid());
    }

    public function testCmsListsTheItemsAndWarnsWhenAllAreCancelled(): void
    {
        $p = $this->product(10);
        [$order, $withdrawal] = $this->orderWithWithdrawal($p, 'Nur Band 2');
        $fields = $withdrawal->getCMSFields();
        $this->assertInstanceOf(GridField::class, $fields->dataFieldByName('OrderItemsCancellation'));
        $this->assertNull($fields->fieldByName('Root.Main.OrderItemsWholeWarning'));
        $this->assertArrayHasKey('CancelledQuantity', $this->item($order)->summaryFields());

        $this->cancel($order, 3);
        $withdrawal->saveCancellationRecordedMarker(1);
        $withdrawal->write();
        $this->assertTrue($withdrawal->isWholeOrderCancelledDespiteItems());
        $this->assertNotNull($withdrawal->getCMSFields()->fieldByName('Root.Main.OrderItemsWholeWarning'));
    }

    public function testDisabledLeavesWithdrawalAndStockAlone(): void
    {
        Config::modify()->set(Withdrawal::class, 'item_cancellation', false);
        $p = $this->product(10);
        [$order, $withdrawal] = $this->orderWithWithdrawal($p);
        $this->cancel($order, 2);
        $withdrawal->Processed = true;
        $withdrawal->write();
        $this->assertSame(7, $this->stock($p));
        $this->assertNull($withdrawal->getCMSFields()->dataFieldByName('OrderItemsCancellation'));
        $this->assertArrayNotHasKey('CancelledQuantity', $this->item($order)->summaryFields());
        $this->assertNull($this->item($order)->getCMSFields()->dataFieldByName('CancelledQuantity'));
    }
}
