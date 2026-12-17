<?php

namespace Atwx\Checkout\Tests\Unit;

use Atwx\Checkout\Adjustment\WeightShippingCalculator;
use Atwx\Checkout\Extension\PurchasableExtension;
use Atwx\Checkout\Model\Discount;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\OrderAdjustment;
use Atwx\Checkout\Model\ShippingRate;
use Atwx\Checkout\Service\CartService;
use Atwx\Checkout\Service\OrderService;
use Atwx\Checkout\Tests\Fixture\TestPurchasable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use SilverStripe\Control\Session;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Group;
use SilverStripe\Security\Member;

class AdjustmentTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected static $extra_dataobjects = [
        TestPurchasable::class,
    ];

    protected static $required_extensions = [
        TestPurchasable::class => [PurchasableExtension::class],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->logOut();
        DBDatetime::set_mock_now('2026-06-15 12:00:00');
        // Weight steps without regions (a project may have switched regions on).
        Config::modify()->set(\Atwx\Checkout\Model\ShippingZone::class, 'enabled', false);
        Config::modify()->set(OrderService::class, 'order_number_format', 'ORD-{year}-{seq:05}');
        Injector::inst()->registerService(CartService::create()->setSession(new Session([])), CartService::class);
        foreach ([[500, 2.50], [1000, 4.50], [2000, 6.90]] as [$weight, $price]) {
            ShippingRate::create(['MaxWeight' => $weight, 'Price' => $price])->write();
        }
    }

    protected function tearDown(): void
    {
        DBDatetime::clear_mock_now();
        parent::tearDown();
    }

    private function cartWith(float $price, int $weight, int $quantity = 1): Order
    {
        $p = TestPurchasable::create(['Title' => 'Buch', 'Price' => $price, 'Weight' => $weight]);
        $p->write();
        return CartService::singleton()->add($p, $quantity)->Order();
    }

    private function lines(Order $cart): array
    {
        $cart = Order::get()->byID($cart->ID);
        $lines = [];
        foreach ($cart->Adjustments() as $a) {
            $lines[$a->Type] = (float) $a->Amount;
        }
        return $lines;
    }

    private function discount(array $data, array $groups = []): Discount
    {
        $discount = Discount::create($data);
        $discount->write();
        foreach ($groups as $group) {
            $discount->Groups()->add($group);
        }
        return $discount;
    }

    public function testShippingUsesTheMatchingWeightStep(): void
    {
        $cart = $this->cartWith(20, 300, 2); // 600 g
        $this->assertSame(['shipping' => 4.50], $this->lines($cart));
        $this->assertSame(44.50, (float) Order::get()->byID($cart->ID)->TotalAmount);
    }

    public function testHeavierThanAllStepsPaysTheHighest(): void
    {
        $cart = $this->cartWith(20, 3000);
        $this->assertSame(['shipping' => 6.90], $this->lines($cart));
    }

    public function testNoShippingWithoutWeight(): void
    {
        $cart = $this->cartWith(20, 0); // e.g. a download
        $this->assertSame([], $this->lines($cart));
        $this->assertSame(20.0, (float) Order::get()->byID($cart->ID)->TotalAmount);
    }

    public function testFreeShippingThresholdCountsGoodsAfterDiscount(): void
    {
        Config::modify()->set(WeightShippingCalculator::class, 'free_shipping_from', 100);
        $cart = $this->cartWith(105, 400);
        $this->assertSame(['shipping' => 0.0], $this->lines($cart));

        $this->discount(['Title' => 'Kurs', 'Code' => 'KURS', 'Percent' => 10]);
        CartService::singleton()->applyDiscountCode(Order::get()->byID($cart->ID), 'KURS');
        // 105 - 10.50 = 94.50 < 100: shipping is charged again.
        $this->assertSame(['discount' => -10.50, 'shipping' => 2.50], $this->lines($cart));
    }

    public function testDiscountCodeIsAppliedCaseInsensitively(): void
    {
        $this->discount(['Title' => 'Kurs', 'Code' => 'KURS2026', 'Percent' => 10]);
        $cart = $this->cartWith(40, 400);

        $this->assertNull(CartService::singleton()->applyDiscountCode($cart, ' kurs2026 '));

        $cart = Order::get()->byID($cart->ID);
        $this->assertSame('KURS2026', $cart->DiscountCode);
        $this->assertSame(['discount' => -4.0, 'shipping' => 2.50], $this->lines($cart));
        $this->assertSame(38.50, (float) $cart->TotalAmount);
        $this->assertSame('KURS2026', $cart->Adjustments()->filter('Type', 'discount')->first()->Reference);

        CartService::singleton()->removeDiscountCode($cart);
        $this->assertSame(['shipping' => 2.50], $this->lines($cart));
    }

    #[DataProvider('invalidCodes')]
    public function testInvalidCodesAreRefused(array $data): void
    {
        $this->discount(array_merge(['Title' => 'X', 'Code' => 'CODE', 'Percent' => 10], $data));
        $cart = $this->cartWith(40, 400);
        $this->expectException(InvalidArgumentException::class);
        CartService::singleton()->applyDiscountCode($cart, 'CODE');
    }

    public static function invalidCodes(): array
    {
        return [
            'inactive' => [['Active' => false]],
            'expired' => [['ValidUntil' => '2026-06-14']],
            'not yet valid' => [['ValidFrom' => '2026-06-16']],
            'unknown' => [['Code' => 'OTHER']],
        ];
    }

    public function testExpiredCodeStopsApplyingInTheCart(): void
    {
        $this->discount(['Title' => 'Kurs', 'Code' => 'KURS', 'Percent' => 10, 'ValidUntil' => '2026-06-15']);
        $cart = $this->cartWith(40, 0);
        CartService::singleton()->applyDiscountCode($cart, 'KURS');
        $this->assertSame(['discount' => -4.0], $this->lines($cart));

        DBDatetime::set_mock_now('2026-06-16 08:00:00');
        CartService::singleton()->recalculate(Order::get()->byID($cart->ID));
        $this->assertSame([], $this->lines($cart));
    }

    public function testGroupDiscountAppliesToMembersAndTheBestDiscountWins(): void
    {
        $group = Group::create(['Title' => 'Buchhandel']);
        $group->write();
        $this->discount(['Title' => 'Buchhandel', 'Percent' => 25], [$group]);
        $this->discount(['Title' => 'Kurs', 'Code' => 'KURS', 'Percent' => 10]);

        $member = Member::create(['Email' => 'buch@example.org']);
        $member->write();
        $member->Groups()->add($group);
        $this->logInAs($member);

        $cart = $this->cartWith(40, 0);
        $this->assertSame((int) $member->ID, (int) Order::get()->byID($cart->ID)->MemberID);
        $this->assertSame(['discount' => -10.0], $this->lines($cart));

        // A lower code does not add up; the customer is told so.
        $notice = CartService::singleton()->applyDiscountCode(Order::get()->byID($cart->ID), 'KURS');
        $this->assertNotNull($notice);
        $this->assertSame(['discount' => -10.0], $this->lines($cart));
    }

    public function testGroupDiscountDoesNotApplyToGuests(): void
    {
        $group = Group::create(['Title' => 'Buchhandel']);
        $group->write();
        $this->discount(['Title' => 'Buchhandel', 'Percent' => 25], [$group]);
        $this->assertSame([], $this->lines($this->cartWith(40, 0)));
    }

    public function testCodeRestrictedToGroupsIsRefusedForOthers(): void
    {
        $group = Group::create(['Title' => 'Mitglieder']);
        $group->write();
        $this->discount(['Title' => 'Intern', 'Code' => 'INTERN', 'Percent' => 15], [$group]);
        $cart = $this->cartWith(40, 0);
        $this->expectException(InvalidArgumentException::class);
        CartService::singleton()->applyDiscountCode($cart, 'INTERN');
    }

    public function testAdjustmentsAreFrozenOncePlaced(): void
    {
        $cart = $this->cartWith(20, 300);
        $order = OrderService::singleton()->placeCart($cart, ['Email' => 'a@example.org']);
        $this->assertSame(22.50, (float) $order->TotalAmount);

        ShippingRate::get()->first()->update(['Price' => 99])->write();
        CartService::singleton()->recalculate($order);
        $this->assertSame(['shipping' => 2.50], $this->lines($order));
        $this->assertSame(22.50, (float) Order::get()->byID($order->ID)->TotalAmount);
    }

    public function testUnchangedAdjustmentsAreNotRewritten(): void
    {
        $cart = $this->cartWith(20, 300);
        $id = OrderAdjustment::get()->filter('OrderID', $cart->ID)->first()->ID;
        CartService::singleton()->recalculate(Order::get()->byID($cart->ID));
        $this->assertSame($id, OrderAdjustment::get()->filter('OrderID', $cart->ID)->first()->ID);
    }

    public function testDiscountValidation(): void
    {
        $this->discount(['Title' => 'A', 'Code' => 'SAME', 'Percent' => 10]);
        $this->assertFalse(Discount::create(['Title' => 'B', 'Code' => 'SAME', 'Percent' => 10])->validate()->isValid());
        $this->assertFalse(Discount::create(['Title' => 'C', 'Percent' => 0])->validate()->isValid());
        $this->assertFalse(Discount::create(['Title' => 'D', 'Percent' => 5, 'ValidFrom' => '2026-02-01', 'ValidUntil' => '2026-01-01'])->validate()->isValid());
        // Several group discounts without a code are fine.
        $this->discount(['Title' => 'E', 'Percent' => 5]);
        $this->assertTrue(Discount::create(['Title' => 'F', 'Percent' => 5])->validate()->isValid());
    }

    public function testCmsFieldsBuild(): void
    {
        $this->assertNotNull(Discount::create()->getCMSFields()->dataFieldByName('Groups'));
        $this->assertNotNull(ShippingRate::create()->getCMSFields()->dataFieldByName('MaxWeight'));
        $cart = $this->cartWith(20, 300);
        $order = OrderService::singleton()->placeCart($cart, ['Email' => 'a@example.org']);
        $this->assertNotNull($order->getCMSFields()->dataFieldByName('Adjustments'));
    }
}
