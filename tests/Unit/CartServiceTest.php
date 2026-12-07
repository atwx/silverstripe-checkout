<?php

namespace Atwx\Checkout\Tests\Unit;

use Atwx\Checkout\Extension\PurchasableExtension;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Service\CartService;
use Atwx\Checkout\Service\OrderService;
use Atwx\Checkout\Tests\Fixture\TestPurchasable;
use InvalidArgumentException;
use SilverStripe\Control\Session;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Security\Member;

class CartServiceTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected static $extra_dataobjects = [
        TestPurchasable::class,
    ];

    protected static $required_extensions = [
        TestPurchasable::class => [PurchasableExtension::class],
    ];

    private Session $session;

    protected function setUp(): void
    {
        parent::setUp();
        Config::modify()->set(OrderService::class, 'order_number_format', 'ORD-{year}-{seq:05}');
        $this->session = new Session([]);
        // SapphireTest logs in as ADMIN by default; carts are tested as a guest.
        $this->logOut();
    }

    private function service(): CartService
    {
        return CartService::create()->setSession($this->session);
    }

    private function purchasable(string $title, float $price, bool $active = true): TestPurchasable
    {
        $p = TestPurchasable::create(['Title' => $title, 'Price' => $price, 'IsActive' => $active]);
        $p->write();
        return $p;
    }

    public function testNoCartIsCreatedJustByLooking(): void
    {
        $this->assertNull($this->service()->current());
        $this->assertSame(0, Order::get()->count());
    }

    public function testAddCreatesCartAndMergesSameLine(): void
    {
        $a = $this->purchasable('A', 10);
        $service = $this->service();
        $service->add($a);
        $service->add($a, 2);

        $cart = $service->current();
        $this->assertTrue($cart->isCart());
        $this->assertSame('', (string) $cart->OrderNumber);
        $this->assertCount(1, $cart->Items());
        $this->assertSame(3, $cart->getItemCount());
        $this->assertEqualsWithDelta(30.0, (float) $cart->TotalAmount, 0.001);
        // The cart is found again through the session.
        $this->assertSame($cart->ID, CartService::create()->setSession($this->session)->current()->ID);
    }

    public function testQuantityIsCappedAndZeroRemoves(): void
    {
        Config::modify()->set(CartService::class, 'max_quantity', 5);
        $a = $this->purchasable('A', 10);
        $service = $this->service();
        $item = $service->add($a, 20);
        $this->assertSame(5, (int) $item->Quantity);

        $service->setQuantity($item->ID, 2);
        $this->assertSame(2, $service->current()->getItemCount());

        $service->setQuantity($item->ID, 0);
        $cart = $service->current();
        $this->assertSame(0, $cart->getItemCount());
        $this->assertEqualsWithDelta(0.0, (float) $cart->TotalAmount, 0.001);
    }

    public function testInactivePurchasableCannotBeAdded(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service()->add($this->purchasable('X', 5, false));
    }

    public function testCartFollowsPriceChangesAndDropsUnavailableItems(): void
    {
        $a = $this->purchasable('A', 10);
        $b = $this->purchasable('B', 20);
        $service = $this->service();
        $service->add($a);
        $service->add($b);

        $a->Price = 12;
        $a->write();
        $b->IsActive = false;
        $b->write();

        $cart = $service->current();
        $service->recalculate($cart);
        $this->assertCount(1, $cart->Items());
        $this->assertEqualsWithDelta(12.0, (float) $cart->Items()->first()->PriceSnapshot, 0.001);
        $this->assertEqualsWithDelta(12.0, (float) $cart->TotalAmount, 0.001);
    }

    public function testCartsOfOtherMembersAreIgnoredAndGuestCartIsAdopted(): void
    {
        $a = $this->purchasable('A', 10);
        $service = $this->service();
        $service->add($a);
        $guestCart = $service->current();

        $member = Member::create(['Email' => 'kundin@example.com']);
        $member->write();
        $this->logInAs($member);
        $cart = $service->current();
        $this->assertSame($guestCart->ID, $cart->ID);
        $this->assertSame($member->ID, (int) $cart->MemberID);

        // Another member in the same session does not see that cart.
        $other = Member::create(['Email' => 'other@example.com']);
        $other->write();
        $this->logInAs($other);
        $this->assertNull($service->current());
    }

    public function testGuestCartIsMergedIntoMembersExistingCart(): void
    {
        $a = $this->purchasable('A', 10);
        $b = $this->purchasable('B', 20);
        $member = Member::create(['Email' => 'kundin@example.com']);
        $member->write();

        // Earlier visit (other device): logged-in cart with A.
        $this->logInAs($member);
        CartService::create()->setSession(new Session([]))->add($a);
        $this->logOut();

        // Now as guest: A and B, then log in.
        $service = $this->service();
        $service->add($a);
        $service->add($b);
        $this->logInAs($member);
        $cart = $service->current();

        $this->assertSame(1, Order::get()->filter('Status', 'cart')->count());
        $this->assertSame(3, $cart->getItemCount());
        $this->assertEqualsWithDelta(40.0, (float) $cart->TotalAmount, 0.001);
    }

    public function testPlaceCartFreezesAndNumbersTheOrder(): void
    {
        $a = $this->purchasable('A', 10);
        $service = $this->service();
        $service->add($a, 2);
        // An abandoned cart must not consume an order number.
        CartService::create()->setSession(new Session([]))->add($a);

        $order = OrderService::create()->placeCart($service->current(), ['Email' => 'k@example.com', 'Name' => 'K']);
        $service->forget();

        $this->assertSame('pending', $order->Status);
        $this->assertMatchesRegularExpression('/^ORD-\d{4}-00001$/', $order->OrderNumber);
        $this->assertNotEmpty($order->PlacedAt);
        $this->assertNull($service->current());

        $a->Price = 99;
        $a->write();
        $this->assertEqualsWithDelta(20.0, (float) Order::get()->byID($order->ID)->TotalAmount, 0.001);
    }

    public function testEmptyCartCannotBePlaced(): void
    {
        $cart = Order::create(['Status' => Order::STATUS_CART]);
        $cart->write();
        $this->expectException(InvalidArgumentException::class);
        OrderService::create()->placeCart($cart, ['Email' => 'k@example.com']);
    }
}
