<?php

namespace Atwx\Checkout\Tests\Unit;

use Atwx\Checkout\Extension\PurchasableExtension;
use Atwx\Checkout\Extension\StockExtension;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Service\CartService;
use Atwx\Checkout\Service\OrderService;
use Atwx\Checkout\Service\StockService;
use Atwx\Checkout\Tests\Fixture\TestPurchasable;
use InvalidArgumentException;
use SilverStripe\Control\Session;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\DB;

class StockTest extends SapphireTest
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
        Config::modify()->set(OrderService::class, 'order_number_format', 'ORD-{year}-{seq:05}');
        Injector::inst()->registerService(CartService::create()->setSession(new Session([])), CartService::class);
    }

    private function product(?int $stock, float $price = 10): TestPurchasable
    {
        $p = TestPurchasable::create(['Title' => 'Buch ' . $stock, 'Price' => $price, 'TrackStock' => $stock !== null, 'Stock' => (int) $stock]);
        $p->write();
        return $p;
    }

    private function stock(TestPurchasable $p): int
    {
        return (int) TestPurchasable::get()->byID($p->ID)->Stock;
    }

    private function place(Order $cart): Order
    {
        return OrderService::singleton()->placeCart(Order::get()->byID($cart->ID), ['Email' => 'a@example.org']);
    }

    public function testSoldOutCannotBePurchased(): void
    {
        $p = $this->product(0);
        $this->assertTrue($p->isSoldOut());
        $this->assertFalse($p->CanPurchase());
        $this->assertStringContainsString('Vergriffen', (string) $p->AddToCartForm());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('vergriffen');
        CartService::singleton()->add($p);
    }

    public function testUntrackedStockIsUnlimited(): void
    {
        $p = $this->product(null);
        $this->assertFalse($p->isSoldOut());
        $this->assertNull($p->getStockLeft());
        CartService::singleton()->add($p, 50);
        $this->assertSame(99, CartService::singleton()->maxQuantityFor($p));
    }

    public function testQuantityIsLimitedToStock(): void
    {
        $p = $this->product(3);
        $item = CartService::singleton()->add($p, 2);
        $this->assertSame(3, $item->MaxQuantity());
        try {
            CartService::singleton()->add($p, 2);
            $this->fail('Adding beyond the stock must fail');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('nur noch 3', $e->getMessage());
        }
        $this->expectException(InvalidArgumentException::class);
        CartService::singleton()->setQuantity($item->ID, 4);
    }

    public function testCartFollowsLowerStock(): void
    {
        $p = $this->product(5);
        $item = CartService::singleton()->add($p, 4);
        $p->Stock = 2;
        $p->write();
        CartService::singleton()->recalculate($item->Order());
        $this->assertSame(2, (int) $item->Order()->Items()->first()->Quantity);

        $p->Stock = 0;
        $p->write();
        CartService::singleton()->recalculate($item->Order());
        $this->assertSame(0, $item->Order()->Items()->count());
    }

    public function testPlacingDeductsOnlyTrackedStock(): void
    {
        $tracked = $this->product(5);
        $untracked = $this->product(null);
        CartService::singleton()->add($tracked, 2);
        $cart = CartService::singleton()->add($untracked, 1)->Order();

        $order = $this->place($cart);

        $this->assertTrue((bool) Order::get()->byID($order->ID)->StockDeducted);
        $this->assertSame(3, $this->stock($tracked));
        $this->assertSame(0, $this->stock($untracked));
    }

    public function testFailingLineRollsBackThePlacement(): void
    {
        $a = $this->product(5);
        $b = $this->product(5);
        CartService::singleton()->add($a, 2);
        $cart = CartService::singleton()->add($b, 2)->Order();
        // Someone else bought b between the customer's last look and the order.
        $b->Stock = 1;
        $b->write();
        $cart = Order::get()->byID($cart->ID);

        try {
            DB::get_conn()->withTransaction(function () use ($cart) {
                StockService::singleton()->deduct($cart);
            });
            $this->fail('Deducting more than in stock must fail');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString($b->Title, $e->getMessage());
        }
        $this->assertSame(5, $this->stock($a));
        $this->assertSame(1, $this->stock($b));
        $this->assertTrue(Order::get()->byID($cart->ID)->isCart());
    }

    public function testCancellingRestoresStockOnce(): void
    {
        $p = $this->product(5);
        $order = $this->place(CartService::singleton()->add($p, 2)->Order());
        $this->assertSame(3, $this->stock($p));

        $order->markAsCancelled();
        $this->assertSame(5, $this->stock($p));
        $this->assertFalse((bool) Order::get()->byID($order->ID)->StockDeducted);

        // Restoring again changes nothing.
        StockService::singleton()->restore(Order::get()->byID($order->ID));
        $this->assertSame(5, $this->stock($p));
    }

    public function testProcessingStatusCancelledRestoresAndBackDeducts(): void
    {
        $p = $this->product(5);
        $order = $this->place(CartService::singleton()->add($p, 2)->Order());
        $order->markAsCompleted();
        $order = Order::get()->byID($order->ID);
        $this->assertSame('new', $order->ProcessingStatus);

        $order->ProcessingStatus = 'cancelled';
        $order->write();
        $this->assertSame(5, $this->stock($p));

        $order = Order::get()->byID($order->ID);
        $order->ProcessingStatus = 'processing';
        $order->write();
        $this->assertSame(3, $this->stock($p));
        $this->assertTrue((bool) Order::get()->byID($order->ID)->StockDeducted);

        // Other changes leave the stock alone.
        $order = Order::get()->byID($order->ID);
        $order->ProcessingStatus = 'shipped';
        $order->write();
        $this->assertSame(3, $this->stock($p));
    }

    public function testFormerPrice(): void
    {
        $p = $this->product(null, 31.80);
        $this->assertFalse($p->HasReducedPrice());
        $this->assertStringNotContainsString('<del', (string) $p->PriceTag());

        $p->RegularPrice = 39.80;
        $this->assertTrue($p->HasReducedPrice());
        $html = (string) $p->PriceTag();
        $this->assertStringContainsString('<del', $html);
        $this->assertStringContainsString('39,80', $html);
        $this->assertStringContainsString('31,80', $html);
    }
}
