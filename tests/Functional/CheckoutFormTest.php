<?php

namespace Atwx\Checkout\Tests\Functional;

use Atwx\Checkout\Extension\PurchasableExtension;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Page\CheckoutPage;
use Atwx\Checkout\Payment\GatewayRegistry;
use Atwx\Checkout\Payment\Invoice\InvoiceGateway;
use Atwx\Checkout\Payment\Mock\MockGateway;
use Atwx\Checkout\Service\CheckoutService;
use Atwx\Checkout\Service\CustomerService;
use Atwx\Checkout\Service\OrderMailer;
use Atwx\Checkout\Tests\Fixture\TestPurchasable;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\Security\Member;
use SilverStripe\Security\PasswordEncryptor;

class CheckoutFormTest extends FunctionalTest
{
    protected $usesDatabase = true;

    protected $autoFollowRedirection = false;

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
        'PaymentMethod' => 'invoice',
        'AcceptTerms' => '1',
        'AcceptPrivacy' => '1',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->logOut();
        Config::modify()->set(GatewayRegistry::class, 'gateways', [
            'invoice' => ['class' => InvoiceGateway::class],
            // Registry keys must match the gateway's code (Payment.GatewayCode).
            'mock' => ['class' => MockGateway::class, 'result' => 'failed'],
        ]);
        Config::modify()->set(CheckoutService::class, 'payment_methods', ['invoice', 'mock']);
        Config::modify()->set(OrderMailer::class, 'shop_email', 'shop@example.org');
        if (class_exists(CheckoutPage::class)) {
            // The standalone checkout is only served when there is no CheckoutPage.
            foreach (CheckoutPage::get() as $page) {
                $page->doArchive();
            }
        }
    }

    private function fillCart(float $price = 24.80): void
    {
        $p = TestPurchasable::create(['Title' => 'Archivbuch', 'Price' => $price]);
        $p->write();
        $this->post('checkout/cart/add', ['PurchasableClass' => TestPurchasable::class, 'PurchasableID' => $p->ID, 'Quantity' => 2]);
    }

    private function placedOrder(): ?Order
    {
        return Order::get()->exclude('Status', Order::STATUS_CART)->first();
    }

    public function testEmptyCartShowsNoForm(): void
    {
        $response = $this->get('checkout');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('checkout-empty', $response->getBody());
        $this->assertStringNotContainsString('doPlaceOrder', $response->getBody());
        $this->assertStringContainsString('no-store', (string) $response->getHeader('Cache-Control'));
    }

    public function testFormShowsCartAndPaymentMethods(): void
    {
        $this->fillCart();
        $body = $this->get('checkout')->getBody();
        $this->assertStringContainsString('Form_CheckoutForm', $body);
        $this->assertStringContainsString('Archivbuch', $body);
        $this->assertStringContainsString('49,60', $body);
        $this->assertStringContainsString('Kauf auf Rechnung', $body);
        $this->assertStringContainsString('name="PaymentMethod"', $body);
    }

    public function testInvoiceOrderGoesToThanksPage(): void
    {
        $this->fillCart();
        $this->get('checkout');
        $response = $this->submitForm('Form_CheckoutForm', 'action_doPlaceOrder', self::DATA);

        $order = $this->placedOrder();
        $this->assertNotNull($order);
        $this->assertSame('completed', $order->Status);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringEndsWith('/checkout/thanks/' . $order->AccessToken, (string) $response->getHeader('Location'));

        $thanks = $this->get('checkout/thanks/' . $order->AccessToken);
        $this->assertSame(200, $thanks->getStatusCode());
        $this->assertStringContainsString($order->OrderNumber, $thanks->getBody());
        $this->assertStringContainsString('Bismarckstr. 32', $thanks->getBody());
        $this->assertEmailSent('kunde@example.org');

        // The cart is empty afterwards.
        $this->assertStringContainsString('checkout-empty', $this->get('checkout')->getBody());
    }

    public function testMissingTermsAndShippingFieldsAreRejected(): void
    {
        $this->fillCart();
        $this->get('checkout');
        $data = self::DATA;
        unset($data['AcceptTerms']);
        $data['SeparateShipping'] = '1';
        $this->submitForm('Form_CheckoutForm', 'action_doPlaceOrder', $data);

        $this->assertNull($this->placedOrder());
        $body = $this->get('checkout')->getBody();
        $this->assertStringContainsString('Bitte bestätigen Sie die AGB', $body);
        $this->assertMatchesRegularExpression('/Form_CheckoutForm_ShippingCity_Holder.*?class="message/s', $body);
    }

    public function testMissingPrivacyConfirmationIsRejected(): void
    {
        $this->fillCart();
        $this->get('checkout');
        $data = self::DATA;
        unset($data['AcceptPrivacy']);
        $this->submitForm('Form_CheckoutForm', 'action_doPlaceOrder', $data);

        $this->assertNull($this->placedOrder());
        $this->assertStringContainsString('Datenschutzerklärung gelesen', $this->get('checkout')->getBody());
    }

    public function testPrivacyConfirmationCanBeSwitchedOff(): void
    {
        Config::modify()->set(CheckoutService::class, 'privacy_confirmation', false);
        $this->fillCart();
        $this->assertStringNotContainsString('AcceptPrivacy', $this->get('checkout')->getBody());
        $data = self::DATA;
        unset($data['AcceptPrivacy']);
        $this->submitForm('Form_CheckoutForm', 'action_doPlaceOrder', $data);
        $this->assertNotNull($this->placedOrder());
    }

    public function testGuestCanCreateAccountWithOrder(): void
    {
        $this->fillCart();
        $this->get('checkout');
        $this->submitForm('Form_CheckoutForm', 'action_doPlaceOrder', self::DATA + [
            'CreateAccount' => '1',
            'Password[_Password]' => 'Archiv-2026!',
            'Password[_ConfirmPassword]' => 'Archiv-2026!',
        ]);

        $order = $this->placedOrder();
        $this->assertNotNull($order);
        $member = Member::get()->filter('Email', 'kunde@example.org')->first();
        $this->assertNotNull($member);
        $this->assertSame('Erika', $member->FirstName);
        $this->assertSame($member->ID, (int) $order->MemberID);
        $this->assertTrue($member->inGroup(CustomerService::singleton()->customerGroup()));
        $this->assertTrue(PasswordEncryptor::create_for_algorithm($member->PasswordEncryption)->check($member->Password, 'Archiv-2026!', $member->Salt, $member));
        // Addresses of the first order are kept in the account.
        $this->assertSame('Bismarckstr. 32', $member->BillingAddress()->Street);
        // Logged in afterwards: the checkout offers no login any more.
        $this->assertStringNotContainsString('CreateAccount', $this->get('checkout')->getBody());
    }

    public function testCreateAccountNeedsPasswordAndFreeEmail(): void
    {
        $this->fillCart();
        $this->get('checkout');
        $this->submitForm('Form_CheckoutForm', 'action_doPlaceOrder', self::DATA + ['CreateAccount' => '1']);
        $this->assertNull($this->placedOrder());
        $this->assertStringContainsString('Bitte wählen Sie ein Passwort', $this->get('checkout')->getBody());

        Member::create(['Email' => 'kunde@example.org'])->write();
        $this->submitForm('Form_CheckoutForm', 'action_doPlaceOrder', self::DATA + [
            'CreateAccount' => '1',
            'Password[_Password]' => 'Archiv-2026!',
            'Password[_ConfirmPassword]' => 'Archiv-2026!',
        ]);
        $this->assertNull($this->placedOrder());
        $body = $this->get('checkout')->getBody();
        $this->assertStringContainsString('gibt es schon ein Kundenkonto', $body);
        $this->assertStringNotContainsString('Archiv-2026!', $body);
    }

    public function testWithoutCreateAccountNoMemberIsCreated(): void
    {
        $this->fillCart();
        $this->get('checkout');
        $this->submitForm('Form_CheckoutForm', 'action_doPlaceOrder', self::DATA);
        $this->assertNotNull($this->placedOrder());
        $this->assertFalse(Member::get()->filter('Email', 'kunde@example.org')->exists());
    }

    public function testChangedCartTotalIsRejected(): void
    {
        $this->fillCart();
        $this->get('checkout');
        $this->submitForm('Form_CheckoutForm', 'action_doPlaceOrder', ['CartTotal' => '1.00'] + self::DATA);
        $this->assertNull($this->placedOrder());
    }

    public function testFailedPaymentShowsCancelledPageWithRetry(): void
    {
        $this->fillCart();
        $this->get('checkout');
        $response = $this->submitForm('Form_CheckoutForm', 'action_doPlaceOrder', ['PaymentMethod' => 'mock'] + self::DATA);

        $order = $this->placedOrder();
        $this->assertSame('pending', $order->Status);
        // The mock gateway sends the customer to the return URL, which routes to "cancelled".
        $return = $this->get((string) $response->getHeader('Location'));
        $this->assertStringContainsString('/checkout/cancelled/' . $order->AccessToken, (string) $return->getHeader('Location'));

        $cancelled = $this->get('checkout/cancelled/' . $order->AccessToken);
        $this->assertSame(200, $cancelled->getStatusCode());
        $this->assertStringContainsString('checkout/retry/' . $order->AccessToken, $cancelled->getBody());

        $retry = $this->post('checkout/retry/' . $order->AccessToken, ['PaymentMethod' => 'invoice']);
        $this->assertStringEndsWith('/checkout/thanks/' . $order->AccessToken, (string) $retry->getHeader('Location'));
        $this->assertSame('completed', Order::get()->byID($order->ID)->Status);
    }

    public function testRetryNeedsPostAndOfferedMethod(): void
    {
        $order = Order::create(['Status' => 'pending', 'TotalAmount' => 10, 'Currency' => 'EUR']);
        $order->write();
        $this->assertSame(400, $this->get('checkout/retry/' . $order->AccessToken)->getStatusCode());
        $this->assertSame(400, $this->post('checkout/retry/' . $order->AccessToken, ['PaymentMethod' => 'mollie'])->getStatusCode());
    }

    public function testUnknownTokensAndCartsAre404(): void
    {
        $this->assertSame(404, $this->get('checkout/thanks/' . str_repeat('a', 40))->getStatusCode());
        $this->assertSame(404, $this->get('checkout/thanks/not-a-token')->getStatusCode());
        $cart = Order::create(['Status' => Order::STATUS_CART]);
        $cart->write();
        $this->assertSame(404, $this->get('checkout/thanks/' . $cart->AccessToken)->getStatusCode());
    }

    public function testCmsCheckoutPage(): void
    {
        if (!class_exists(CheckoutPage::class)) {
            $this->markTestSkipped('silverstripe/cms is not installed');
        }
        $page = CheckoutPage::create(['Title' => 'Kasse', 'URLSegment' => 'kasse', 'ThanksContent' => '<p>Danke aus dem CMS</p>']);
        $page->write();
        $page->publishSingle();

        $this->assertMatchesRegularExpression('#/kasse/?$#', (string) $this->get('checkout')->getHeader('Location'));

        $this->fillCart();
        $this->get('kasse/');
        $response = $this->submitForm('Form_CheckoutForm', 'action_doPlaceOrder', self::DATA);
        $order = $this->placedOrder();
        $this->assertStringContainsString('/kasse/thanks/' . $order->AccessToken, (string) $response->getHeader('Location'));

        $thanks = $this->get('kasse/thanks/' . $order->AccessToken);
        $this->assertSame(200, $thanks->getStatusCode());
        $this->assertStringContainsString('Danke aus dem CMS', $thanks->getBody());
        $this->assertStringContainsString($order->OrderNumber, $thanks->getBody());
    }
}
