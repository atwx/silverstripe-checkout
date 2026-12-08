<?php

namespace Atwx\Checkout\Tests\Functional;

use Atwx\Checkout\Component\CheckoutComponents;
use Atwx\Checkout\Component\ContactComponent;
use Atwx\Checkout\Extension\PurchasableExtension;
use Atwx\Checkout\Model\Address;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Page\CheckoutPage;
use Atwx\Checkout\Payment\GatewayRegistry;
use Atwx\Checkout\Payment\Invoice\InvoiceGateway;
use Atwx\Checkout\Service\CheckoutService;
use Atwx\Checkout\Tests\Fixture\PlaceOrderSpyExtension;
use Atwx\Checkout\Tests\Fixture\ReferenceComponent;
use Atwx\Checkout\Tests\Fixture\TestPurchasable;
use Atwx\Checkout\Tests\Fixture\VetoComponent;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\Security\Member;

/** The checkout is assembled from components a project can add, replace, move and remove. */
class CheckoutComponentsTest extends FunctionalTest
{
    protected $usesDatabase = true;

    protected $autoFollowRedirection = false;

    protected static $extra_dataobjects = [
        TestPurchasable::class,
    ];

    protected static $required_extensions = [
        TestPurchasable::class => [PurchasableExtension::class],
        CheckoutService::class => [PlaceOrderSpyExtension::class],
    ];

    private const DATA = [
        'Email' => 'kunde@example.org',
        'BillingFirstName' => 'Erika',
        'BillingSurname' => 'Muster',
        'BillingStreet' => 'Bismarckstr. 32',
        'BillingPostalCode' => '35037',
        'BillingCity' => 'Marburg',
        'PaymentMethod' => 'invoice',
        'AcceptTerms' => '1',
        'AcceptPrivacy' => '1',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->logOut();
        Config::modify()->set(GatewayRegistry::class, 'gateways', ['invoice' => ['class' => InvoiceGateway::class]]);
        Config::modify()->set(CheckoutService::class, 'payment_methods', ['invoice']);
        if (class_exists(CheckoutPage::class)) {
            foreach (CheckoutPage::get() as $page) {
                $page->doArchive();
            }
        }
        PlaceOrderSpyExtension::$calls = [];
        CheckoutComponents::singleton()->reset();
    }

    private function configure(array $components): void
    {
        Config::modify()->merge(CheckoutComponents::class, 'components', $components);
        CheckoutComponents::singleton()->reset();
    }

    private function fillCart(): void
    {
        $p = TestPurchasable::create(['Title' => 'Archivbuch', 'Price' => 24.80]);
        $p->write();
        $this->post('checkout/cart/add', ['PurchasableClass' => TestPurchasable::class, 'PurchasableID' => $p->ID, 'Quantity' => 1]);
    }

    private function placedOrder(): ?Order
    {
        return Order::get()->exclude('Status', Order::STATUS_CART)->first();
    }

    public function testDefaultComponentsInOrder(): void
    {
        $this->assertSame(
            ['contact', 'billing', 'shipping', 'account', 'payment', 'note', 'terms', 'privacy'],
            array_keys(CheckoutComponents::singleton()->all())
        );
        $this->assertInstanceOf(ContactComponent::class, CheckoutComponents::singleton()->get('contact'));
    }

    public function testProjectAddsMovesAndRemovesComponents(): void
    {
        $this->configure([
            'shipping' => null,
            'reference' => ['class' => ReferenceComponent::class, 'sort' => 25],
            'note' => ['sort' => 5],
        ]);
        $this->fillCart();
        $body = $this->get('checkout')->getBody();

        $this->assertStringNotContainsString('name="SeparateShipping"', $body);
        $this->assertStringContainsString('checkout-component--reference', $body);
        $positions = array_map(fn ($name) => strpos($body, 'name="' . $name . '"'), ['Note', 'Email', 'BillingCity', 'OrderReference', 'PaymentMethod']);
        $sorted = $positions;
        sort($sorted);
        $this->assertNotContains(false, $positions);
        $this->assertSame($sorted, $positions, 'note (5), contact, billing, reference (25), payment');
    }

    public function testProjectComponentValidatesAndStoresItsData(): void
    {
        $this->configure(['reference' => ['class' => ReferenceComponent::class, 'sort' => 65]]);
        $this->fillCart();
        $this->get('checkout');

        $this->submitForm('Form_CheckoutForm', 'action_doPlaceOrder', self::DATA);
        $this->assertNull($this->placedOrder());
        $this->assertStringContainsString('Ihre Bestellnummer', $this->get('checkout')->getBody());
        $this->submitForm('Form_CheckoutForm', 'action_doPlaceOrder', self::DATA + ['OrderReference' => '1234']);
        $this->assertNull($this->placedOrder());
        $this->assertStringContainsString('Bitte im Format PO-1234 angeben.', $this->get('checkout')->getBody());

        $this->submitForm('Form_CheckoutForm', 'action_doPlaceOrder', self::DATA + ['OrderReference' => 'PO-1234', 'Note' => 'Bitte an die Bibliothek']);
        $order = $this->placedOrder();
        $this->assertNotNull($order);
        $this->assertSame("Bitte an die Bibliothek\nReferenz: PO-1234", $order->CustomerNote);
    }

    public function testRefusedPlacementLeavesNoAccountOrAddresses(): void
    {
        $this->configure(['veto' => ['class' => VetoComponent::class, 'sort' => 90]]);
        $this->fillCart();
        $this->get('checkout');
        $addresses = Address::get()->count();

        $this->submitForm('Form_CheckoutForm', 'action_doPlaceOrder', self::DATA + [
            'CreateAccount' => '1',
            'Password[_Password]' => 'Archiv-2026!',
            'Password[_ConfirmPassword]' => 'Archiv-2026!',
        ]);

        $this->assertNull($this->placedOrder());
        $this->assertFalse(Member::get()->filter('Email', 'kunde@example.org')->exists(), 'the account is rolled back with the order');
        $this->assertSame($addresses, Address::get()->count());
        $body = $this->get('checkout')->getBody();
        $this->assertStringContainsString('Diese Bestellung nehmen wir nicht an.', $body);
        $this->assertStringContainsString('value="Bismarckstr. 32"', $body, 'the entries are kept');
        $this->assertStringNotContainsString('Archiv-2026!', $body);
        // The cart is still there.
        $this->assertStringContainsString('Archivbuch', $body);
    }

    public function testPlacementHooks(): void
    {
        $this->fillCart();
        $this->get('checkout');
        $this->submitForm('Form_CheckoutForm', 'action_doPlaceOrder', self::DATA);

        $order = $this->placedOrder();
        $this->assertNotNull($order);
        $this->assertSame([['before', Order::STATUS_CART], ['after', 'pending', $order->OrderNumber]], PlaceOrderSpyExtension::$calls);
    }

    public function testComponentsWorkWithoutTheForm(): void
    {
        // A custom checkout (e.g. an API) passes the same data to the service.
        $cart = Order::create(['Status' => Order::STATUS_CART]);
        $cart->write();
        $p = TestPurchasable::create(['Title' => 'Archivbuch', 'Price' => 10]);
        $p->write();
        $cart->Items()->add(\Atwx\Checkout\Model\OrderItem::create(['Title' => 'Archivbuch', 'UnitPrice' => 10, 'Quantity' => 1, 'PurchasableClass' => TestPurchasable::class, 'PurchasableID' => $p->ID]));

        CheckoutService::singleton()->placeOrder($cart, self::DATA + ['Phone' => '06421 1', 'Note' => 'Hallo'], 'invoice', '/checkout');

        $order = Order::get()->byID($cart->ID);
        $this->assertSame('kunde@example.org', $order->CustomerEmail);
        $this->assertSame('Erika Muster', $order->CustomerName);
        $this->assertSame('06421 1', $order->CustomerPhone);
        $this->assertSame('Hallo', $order->CustomerNote);
        $this->assertSame('Marburg', $order->BillingAddress()->City);
    }
}
