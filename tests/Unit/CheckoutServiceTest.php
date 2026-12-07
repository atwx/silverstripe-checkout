<?php

namespace Atwx\Checkout\Tests\Unit;

use Atwx\Checkout\Extension\PurchasableExtension;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Payment\GatewayRegistry;
use Atwx\Checkout\Payment\Invoice\InvoiceGateway;
use Atwx\Checkout\Payment\Mock\MockGateway;
use Atwx\Checkout\Service\CartService;
use Atwx\Checkout\Service\CheckoutService;
use Atwx\Checkout\Service\OrderMailer;
use Atwx\Checkout\Service\OrderService;
use Atwx\Checkout\Tests\Fixture\TestPurchasable;
use InvalidArgumentException;
use SilverStripe\Control\Session;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;

class CheckoutServiceTest extends SapphireTest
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
        'Phone' => '06421 1234',
        'Note' => 'Bitte gut verpacken.',
        'BillingFirstName' => 'Erika',
        'BillingSurname' => 'Muster',
        'BillingStreet' => 'Bismarckstr. 32',
        'BillingPostalCode' => '35037',
        'BillingCity' => 'Marburg',
    ];

    private Session $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logOut();
        Config::modify()->set(OrderService::class, 'order_number_format', 'ORD-{year}-{seq:05}');
        Config::modify()->set(GatewayRegistry::class, 'gateways', [
            'invoice' => ['class' => InvoiceGateway::class],
            'mock' => ['class' => MockGateway::class, 'result' => 'paid'],
        ]);
        Config::modify()->set(CheckoutService::class, 'payment_methods', ['invoice', 'mock']);
        Config::modify()->set(OrderMailer::class, 'shop_email', 'shop@example.org');
        Config::modify()->set(OrderMailer::class, 'from', 'noreply@example.org');

        // One cart service with an explicit session, shared with CheckoutService.
        $this->session = new Session([]);
        $cartService = CartService::create()->setSession($this->session);
        Injector::inst()->registerService($cartService, CartService::class);
    }

    private function cart(float $price = 24.80, int $quantity = 2): Order
    {
        $p = TestPurchasable::create(['Title' => 'Buch', 'Price' => $price]);
        $p->write();
        return CartService::singleton()->add($p, $quantity)->Order();
    }

    public function testPaymentMethodsFollowConfigOrder(): void
    {
        $this->assertSame(['invoice', 'mock'], array_keys(CheckoutService::singleton()->paymentMethods()));
    }

    public function testInvoiceOrderCompletesWithAddressesAndMails(): void
    {
        $cart = $this->cart();
        $url = CheckoutService::singleton()->placeOrder($cart, self::DATA, 'invoice', '/kasse');

        $order = Order::get()->byID($cart->ID);
        $this->assertSame('completed', $order->Status);
        $this->assertSame('new', $order->ProcessingStatus);
        $this->assertMatchesRegularExpression('/^ORD-\d{4}-00001$/', $order->OrderNumber);
        $this->assertSame('kunde@example.org', $order->CustomerEmail);
        $this->assertSame('Erika Muster', $order->CustomerName);
        $this->assertSame('06421 1234', $order->CustomerPhone);
        $this->assertSame('Bitte gut verpacken.', $order->CustomerNote);
        $this->assertSame('Marburg', $order->BillingAddress()->City);
        $this->assertFalse($order->HasSeparateShippingAddress());
        $this->assertSame('Marburg', $order->DeliveryAddress()->City);
        $this->assertSame('Kauf auf Rechnung', $order->PaymentMethodLabel());
        $this->assertStringEndsWith('/kasse/thanks/' . $order->AccessToken, $url);
        $this->assertStringEndsWith('/kasse/cancelled/' . $order->AccessToken, $order->CancelUrl);

        // The cart is gone from the session: the next visit starts a new one.
        $this->assertNull(CartService::singleton()->current());

        $this->assertEmailSent('kunde@example.org', null, '/' . preg_quote($order->OrderNumber, '/') . '/');
        $this->assertEmailSent('shop@example.org', null, '/Neue Bestellung/');
    }

    public function testSeparateShippingAddressIsStored(): void
    {
        $cart = $this->cart();
        CheckoutService::singleton()->placeOrder($cart, self::DATA + [
            'SeparateShipping' => '1',
            'ShippingFirstName' => 'Max',
            'ShippingSurname' => 'Muster',
            'ShippingStreet' => 'Am Markt 1',
            'ShippingPostalCode' => '34117',
            'ShippingCity' => 'Kassel',
        ], 'invoice', '/kasse');

        $order = Order::get()->byID($cart->ID);
        $this->assertTrue($order->HasSeparateShippingAddress());
        $this->assertSame('Kassel', $order->DeliveryAddress()->City);
        $this->assertSame('Marburg', $order->BillingAddress()->City);
    }

    public function testShippingFieldsAreIgnoredWithoutSeparateShipping(): void
    {
        $cart = $this->cart();
        CheckoutService::singleton()->placeOrder($cart, self::DATA + ['ShippingCity' => 'Kassel'], 'invoice', '/kasse');
        $this->assertFalse(Order::get()->byID($cart->ID)->HasSeparateShippingAddress());
    }

    public function testRedirectGatewayLeavesOrderPending(): void
    {
        // The mock gateway redirects to the return URL; the order completes on return.
        $cart = $this->cart();
        $url = CheckoutService::singleton()->placeOrder($cart, self::DATA, 'mock', '/kasse');

        $this->assertStringContainsString('checkout/return/', $url);
        $this->assertSame('pending', Order::get()->byID($cart->ID)->Status);
        $this->assertEmailNotSent();
    }

    public function testPaymentMethodNotOfferedIsRefused(): void
    {
        Config::modify()->set(CheckoutService::class, 'payment_methods', ['invoice']);
        $cart = $this->cart();
        $this->expectException(InvalidArgumentException::class);
        try {
            CheckoutService::singleton()->placeOrder($cart, self::DATA, 'mock', '/kasse');
        } finally {
            $this->assertTrue(Order::get()->byID($cart->ID)->isCart());
        }
    }

    public function testCartCannotBePaid(): void
    {
        $cart = $this->cart();
        $this->expectException(InvalidArgumentException::class);
        CheckoutService::singleton()->pay($cart, 'invoice');
    }

    private function assertEmailNotSent(): void
    {
        $this->assertNull($this->findEmail('kunde@example.org'));
    }
}
