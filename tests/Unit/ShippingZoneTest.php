<?php

namespace Atwx\Checkout\Tests\Unit;

use Atwx\Checkout\Extension\PurchasableExtension;
use Atwx\Checkout\Model\Address;
use Atwx\Checkout\Model\CheckoutSettings;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\ShippingRate;
use Atwx\Checkout\Model\ShippingZone;
use Atwx\Checkout\Service\CartService;
use Atwx\Checkout\Service\CheckoutService;
use Atwx\Checkout\Service\OrderMailer;
use Atwx\Checkout\Service\OrderService;
use Atwx\Checkout\Tests\Fixture\TestPurchasable;
use SilverStripe\Control\Session;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Dev\SapphireTest;

/**
 * Shipping regions (ShippingZone.enabled): the country of the cart picks the
 * region, its weight steps the shipping costs; the checkout settles the country.
 */
class ShippingZoneTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected static $extra_dataobjects = [
        TestPurchasable::class,
    ];

    protected static $required_extensions = [
        TestPurchasable::class => [PurchasableExtension::class],
    ];

    private const DATA = [
        'Email' => 'kunde@example.org',
        'BillingFirstName' => 'Erika',
        'BillingSurname' => 'Muster',
        'BillingStreet' => 'Bismarckstr. 32',
        'BillingPostalCode' => '35037',
        'BillingCity' => 'Marburg',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->logOut();
        Config::modify()->set(ShippingZone::class, 'enabled', true);
        Config::modify()->set(Address::class, 'allowed_countries', ['DE', 'AT', 'FR', 'US', 'JP']);
        Config::modify()->set(OrderService::class, 'order_number_format', 'ORD-{year}-{seq:05}');
        Config::modify()->set(CheckoutService::class, 'payment_methods', ['invoice']);
        Config::modify()->set(OrderMailer::class, 'shop_email', 'shop@example.org');
        Injector::inst()->registerService(CartService::create()->setSession(new Session([])), CartService::class);
        ShippingZone::reset();
        CheckoutSettings::reset();

        $this->zone('Deutschland', ['DE'], [[1000, 3.00], [5000, 6.00]]);
        $this->zone('Europa', ['AT', 'FR'], [[1000, 9.00]]);
        $this->zone('Rest der Welt', [], [[1000, 20.00]], true);
        // A weight step without a region belongs to the table without regions.
        ShippingRate::create(['MaxWeight' => 1000, 'Price' => 1.00])->write();
    }

    protected function tearDown(): void
    {
        ShippingZone::reset();
        CheckoutSettings::reset();
        parent::tearDown();
    }

    private function zone(string $title, array $countries, array $rates, bool $fallback = false): ShippingZone
    {
        $zone = ShippingZone::create([
            'Title' => $title,
            'Countries' => json_encode($countries),
            'IsFallback' => $fallback,
        ]);
        $zone->write();
        foreach ($rates as [$weight, $price]) {
            ShippingRate::create(['MaxWeight' => $weight, 'Price' => $price, 'ZoneID' => $zone->ID])->write();
        }
        return $zone;
    }

    private function cart(int $weight = 400, float $price = 20): Order
    {
        $p = TestPurchasable::create(['Title' => 'Buch', 'Price' => $price, 'Weight' => $weight]);
        $p->write();
        return CartService::singleton()->add($p, 1)->Order();
    }

    private function shipping(Order $cart): ?float
    {
        $line = Order::get()->byID($cart->ID)->Adjustments()->find('Type', 'shipping');
        return $line ? (float) $line->Amount : null;
    }

    public function testTheCartStartsInTheDefaultCountry(): void
    {
        $cart = $this->cart();
        $this->assertSame('DE', $cart->getDeliveryCountryCode());
        $this->assertSame('Deutschland', $cart->ShippingZone()->Title);
        $this->assertEqualsWithDelta(3.00, $this->shipping($cart), 0.001);
        $this->assertTrue($cart->ShowsShippingEstimate());
    }

    public function testTheCountryPicksItsRegionAndOthersTheFallback(): void
    {
        $cart = $this->cart();
        CartService::singleton()->setDeliveryCountry($cart, 'FR');
        $this->assertEqualsWithDelta(9.00, $this->shipping($cart), 0.001);
        $this->assertStringContainsString('Frankreich', Order::get()->byID($cart->ID)->Adjustments()->find('Type', 'shipping')->Title);

        CartService::singleton()->setDeliveryCountry($cart, 'US');
        $this->assertSame('Rest der Welt', $cart->ShippingZone()->Title);
        $this->assertEqualsWithDelta(20.00, $this->shipping($cart), 0.001);
    }

    public function testPackagingWeightCountsForTheWeightStep(): void
    {
        CheckoutSettings::current()->update(['PackagingWeightGrams' => 700])->write();
        CheckoutSettings::reset();
        $this->assertEqualsWithDelta(6.00, $this->shipping($this->cart(400)), 0.001);
    }

    public function testCountryNotOfferedIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        CartService::singleton()->setDeliveryCountry($this->cart(), 'XX');
    }

    public function testWithoutFallbackOtherCountriesAreNotDeliverable(): void
    {
        ShippingZone::get()->find('IsFallback', true)->delete();
        $cart = $this->cart();
        CartService::singleton()->setDeliveryCountry($cart, 'JP');
        $this->assertFalse($cart->IsDeliverable());
        $this->assertNull($this->shipping($cart));

        $this->expectException(ValidationException::class);
        CheckoutService::singleton()->placeOrder($cart, self::DATA + ['BillingCountry' => 'JP'], 'invoice', '/kasse');
    }

    public function testOrderIsRefusedWhenTheCountryChangesTheTotal(): void
    {
        $cart = $this->cart();
        try {
            CheckoutService::singleton()->placeOrder($cart, self::DATA + ['BillingCountry' => 'AT'], 'invoice', '/kasse');
            $this->fail('The order should be refused');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Österreich', $e->getMessage());
        }
        // The cart keeps the country (outside the order's transaction), so a second try goes through.
        $cart = Order::get()->byID($cart->ID);
        $this->assertSame('AT', $cart->DeliveryCountry);
        CheckoutService::singleton()->placeOrder($cart, self::DATA + ['BillingCountry' => 'AT'], 'invoice', '/kasse');
        $order = Order::get()->byID($cart->ID);
        $this->assertNotSame(Order::STATUS_CART, $order->Status);
        $this->assertEqualsWithDelta(29.00, (float) $order->TotalAmount, 0.001);
    }

    public function testTheShippingAddressDecidesWhenSeparate(): void
    {
        $cart = $this->cart();
        $data = self::DATA + [
            'BillingCountry' => 'DE',
            'SeparateShipping' => 1,
            'ShippingFirstName' => 'Max',
            'ShippingSurname' => 'Muster',
            'ShippingStreet' => 'Hauptstr. 1',
            'ShippingPostalCode' => '1010',
            'ShippingCity' => 'Wien',
            'ShippingCountry' => 'AT',
        ];
        $this->expectException(ValidationException::class);
        CheckoutService::singleton()->placeOrder($cart, $data, 'invoice', '/kasse');
    }

    public function testDisabledRegionsUseTheTableWithoutRegions(): void
    {
        Config::modify()->set(ShippingZone::class, 'enabled', false);
        $cart = $this->cart();
        $this->assertEqualsWithDelta(1.00, $this->shipping($cart), 0.001);
        $this->assertTrue($cart->IsDeliverable());
        $this->assertFalse($cart->ShowsShippingEstimate());
        $this->assertSame('Versandkosten', Order::get()->byID($cart->ID)->Adjustments()->find('Type', 'shipping')->Title);
    }
}
