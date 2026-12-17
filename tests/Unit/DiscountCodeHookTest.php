<?php

namespace Atwx\Checkout\Tests\Unit;

use Atwx\Checkout\Extension\PurchasableExtension;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Service\CartService;
use Atwx\Checkout\Tests\Fixture\MarkedCodeExtension;
use Atwx\Checkout\Tests\Fixture\TestPurchasable;
use InvalidArgumentException;
use SilverStripe\Control\Session;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;

class DiscountCodeHookTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected static $extra_dataobjects = [
        TestPurchasable::class,
    ];

    protected static $required_extensions = [
        TestPurchasable::class => [PurchasableExtension::class],
        CartService::class => [MarkedCodeExtension::class],
    ];

    private function cart(): Order
    {
        Injector::inst()->registerService(CartService::create()->setSession(new Session([])), CartService::class);
        $p = TestPurchasable::create(['Title' => 'Buch', 'Price' => 10]);
        $p->write();
        return CartService::singleton()->add($p)->Order();
    }

    public function testAnExtensionCanTakeOverACode(): void
    {
        $cart = $this->cart();
        $this->assertSame('marked', CartService::singleton()->applyDiscountCode($cart, ' K-12 ', ['Marked' => '1']));
        $this->assertSame('Marked: K-12', Order::get()->byID($cart->ID)->DiscountCode);
    }

    public function testOtherCodesAreCheckedAsUsual(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CartService::singleton()->applyDiscountCode($this->cart(), 'K-12', ['Code' => 'K-12']);
    }
}
