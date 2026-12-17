<?php

namespace Atwx\Checkout\Tests\Functional;

use Atwx\Checkout\Extension\PurchasableExtension;
use Atwx\Checkout\Page\CartPage;
use Atwx\Checkout\Tests\Fixture\TestPurchasable;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\Security\Member;

class CartControllerTest extends FunctionalTest
{
    protected $usesDatabase = true;

    protected $autoFollowRedirection = false;

    protected static $extra_dataobjects = [
        TestPurchasable::class,
    ];

    protected static $required_extensions = [
        TestPurchasable::class => [PurchasableExtension::class],
    ];

    private const JSON = ['Accept' => 'application/json'];

    protected function setUp(): void
    {
        parent::setUp();
        // SapphireTest logs in as ADMIN by default; shop visitors are guests.
        $this->logOut();
    }

    private function purchasable(float $price = 10): TestPurchasable
    {
        $p = TestPurchasable::create(['Title' => 'Buch', 'Price' => $price]);
        $p->write();
        return $p;
    }

    private function addPost(string $class, int $id, int $quantity = 1)
    {
        return $this->post('checkout/cart/add', [
            'PurchasableClass' => $class,
            'PurchasableID' => $id,
            'Quantity' => $quantity,
        ], self::JSON);
    }

    public function testJsonOfEmptyCart(): void
    {
        $response = $this->get('checkout/cart/json');
        $data = json_decode($response->getBody(), true);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(0, $data['count']);
        $this->assertStringContainsString('checkout-empty', $data['html']);
    }

    public function testAddUpdateRemoveViaJson(): void
    {
        $p = $this->purchasable(12.5);
        $data = json_decode($this->addPost(TestPurchasable::class, $p->ID, 2)->getBody(), true);
        $this->assertTrue($data['added']);
        $this->assertSame(2, $data['count']);
        $this->assertEqualsWithDelta(25.0, $data['total'], 0.001);
        $this->assertStringContainsString('Buch', $data['html']);

        $itemID = $data['items'][0]['id'];
        $data = json_decode($this->post('checkout/cart/update', ['ItemID' => $itemID, 'Quantity' => 3], self::JSON)->getBody(), true);
        $this->assertSame(3, $data['count']);

        $data = json_decode($this->post('checkout/cart/remove', ['ItemID' => $itemID], self::JSON)->getBody(), true);
        $this->assertSame(0, $data['count']);
    }

    public function testOnlyPurchasablesCanBeAdded(): void
    {
        $member = Member::create(['Email' => 'x@example.com']);
        $member->write();
        $this->assertSame(404, $this->addPost(Member::class, $member->ID)->getStatusCode());
        $this->assertSame(404, $this->addPost('No\\Such\\Class', 1)->getStatusCode());
    }

    public function testGetIsNotAllowedForChanges(): void
    {
        $this->assertSame(405, $this->get('checkout/cart/add')->getStatusCode());
    }

    public function testStandaloneCartPageWithoutCartPage(): void
    {
        $p = $this->purchasable();
        $this->addPost(TestPurchasable::class, $p->ID);

        $response = $this->get('checkout/cart');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('data-checkout-cartpage', $response->getBody());
        $this->assertStringContainsString('Buch', $response->getBody());
    }

    public function testFormPostRedirectsBackAndCmsCartPageListsItems(): void
    {
        if (!class_exists(CartPage::class)) {
            $this->markTestSkipped('silverstripe/cms is not installed');
        }
        $page = CartPage::create(['Title' => 'Warenkorb', 'URLSegment' => 'warenkorb']);
        $page->write();
        $page->publishSingle();
        $p = $this->purchasable();

        $response = $this->post('checkout/cart/add', [
            'PurchasableClass' => TestPurchasable::class,
            'PurchasableID' => $p->ID,
            'BackURL' => '/some-page',
        ]);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringEndsWith('/some-page', $response->getHeader('Location'));

        $body = $this->get('warenkorb')->getBody();
        $this->assertStringContainsString('Buch', $body);
        $this->assertStringContainsString('data-checkout-cartpage', $body);

        // The module's own cart URL hands over to the CMS page.
        $this->assertStringEndsWith('/warenkorb', $this->get('checkout/cart')->getHeader('Location'));
    }

    public function testRedirectTargetMustBeOnSite(): void
    {
        $p = $this->purchasable();
        $response = $this->post('checkout/cart/add', [
            'PurchasableClass' => TestPurchasable::class,
            'PurchasableID' => $p->ID,
            'BackURL' => 'https://evil.example.com/',
        ]);
        $this->assertStringNotContainsString('evil.example.com', (string) $response->getHeader('Location'));
    }

    public function testDiscountCodeEndpoints(): void
    {
        \Atwx\Checkout\Model\Discount::create(['Title' => 'Kurs', 'Code' => 'KURS', 'Percent' => 10])->write();
        $p = $this->purchasable(50);

        $this->assertSame(405, $this->get('checkout/cart/discount')->getStatusCode());
        $noCart = $this->post('checkout/cart/discount', ['Code' => 'KURS'], self::JSON);
        $this->assertSame(400, $noCart->getStatusCode());

        $this->addPost(TestPurchasable::class, $p->ID);
        $wrong = $this->post('checkout/cart/discount', ['Code' => 'NOPE'], self::JSON);
        $this->assertSame(400, $wrong->getStatusCode());
        $this->assertSame('Dieser Rabattcode ist nicht gültig.', json_decode($wrong->getBody(), true)['message']);

        $data = json_decode($this->post('checkout/cart/discount', ['Code' => 'KURS'], self::JSON)->getBody(), true);
        $this->assertSame(45.0, (float) $data['total']);
        $this->assertSame('discount', $data['adjustments'][0]['type']);
        $this->assertStringContainsString('KURS', $data['html']);
        $this->assertStringContainsString('removediscount', $data['html']);

        $data = json_decode($this->post('checkout/cart/removediscount', [], self::JSON)->getBody(), true);
        $this->assertSame(50.0, (float) $data['total']);
        $this->assertSame([], $data['adjustments']);
    }

    public function testCountryEndpointNeedsShippingRegions(): void
    {
        \SilverStripe\Core\Config\Config::modify()->set(\Atwx\Checkout\Model\ShippingZone::class, 'enabled', false);
        $this->assertSame(404, $this->post('checkout/cart/country', ['Country' => 'DE'], self::JSON)->getStatusCode());
    }

    public function testCountryEndpointSetsTheCountryAndReturnsTheTotals(): void
    {
        \SilverStripe\Core\Config\Config::modify()->set(\Atwx\Checkout\Model\ShippingZone::class, 'enabled', true);
        \SilverStripe\Core\Config\Config::modify()->set(\Atwx\Checkout\Model\Address::class, 'allowed_countries', ['DE', 'AT']);
        $zone = \Atwx\Checkout\Model\ShippingZone::create(['Title' => 'Inland', 'Countries' => '["DE"]']);
        $zone->write();
        \Atwx\Checkout\Model\ShippingRate::create(['MaxWeight' => 1000, 'Price' => 4, 'ZoneID' => $zone->ID])->write();
        \Atwx\Checkout\Model\ShippingZone::reset();
        $p = TestPurchasable::create(['Title' => 'Buch', 'Price' => 10, 'Weight' => 300]);
        $p->write();
        $this->addPost(TestPurchasable::class, $p->ID);

        $this->assertSame(405, $this->get('checkout/cart/country')->getStatusCode());

        $data = json_decode($this->post('checkout/cart/country', ['Country' => 'DE'], self::JSON)->getBody(), true);
        $this->assertTrue($data['deliverable']);
        $this->assertEqualsWithDelta(14.0, $data['total'], 0.001);
        $this->assertStringContainsString('checkout-totals', $data['totalsHtml']);

        $data = json_decode($this->post('checkout/cart/country', ['Country' => 'AT'], self::JSON)->getBody(), true);
        $this->assertFalse($data['deliverable']);

        $response = $this->post('checkout/cart/country', ['Country' => 'XX'], self::JSON);
        $this->assertSame(400, $response->getStatusCode());

        \SilverStripe\Security\SecurityToken::enable();
        $response = $this->post('checkout/cart/country', ['Country' => 'DE'], self::JSON);
        $this->assertSame(400, $response->getStatusCode());
        \SilverStripe\Security\SecurityToken::disable();
        \Atwx\Checkout\Model\ShippingZone::reset();
    }
}
