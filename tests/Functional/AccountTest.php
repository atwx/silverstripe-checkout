<?php

namespace Atwx\Checkout\Tests\Functional;

use Atwx\Checkout\Model\Address;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Page\AccountPage;
use Atwx\Checkout\Service\CustomerService;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;
use SilverStripe\Security\Validation\RulesPasswordValidator;

/**
 * The customer account at /checkout/account (standalone, no AccountPage).
 */
class AccountTest extends FunctionalTest
{
    protected $usesDatabase = true;

    protected $autoFollowRedirection = false;

    private const PASSWORD = 'Archiv-Marburg-2026!';

    protected function tearDown(): void
    {
        Member::set_password_validator(null);
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->logOut();
        if (class_exists(AccountPage::class)) {
            foreach (AccountPage::get() as $page) {
                $page->doArchive();
            }
        }
    }

    private function customer(string $email = 'kunde@example.org'): Member
    {
        $member = CustomerService::singleton()->register([
            'Email' => $email,
            'FirstName' => 'Erika',
            'Surname' => 'Muster',
            'Password' => self::PASSWORD,
        ]);
        $this->assertNotNull($member);
        return $member;
    }

    private function order(Member $member, string $status = 'pending'): Order
    {
        $order = Order::create(['Status' => $status, 'MemberID' => $member->ID, 'OrderNumber' => 'ORD-' . uniqid(), 'PlacedAt' => '2026-12-01 10:00:00', 'TotalAmount' => 10]);
        $order->write();
        return $order;
    }

    public function testGuestSeesLoginAndProtectedPagesRedirect(): void
    {
        $body = $this->get('checkout/account')->getBody();
        $this->assertStringContainsString('Form_LoginForm', $body);
        $this->assertStringContainsString('checkout/account/register', $body);

        $response = $this->get('checkout/account/orders');
        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringContainsString('checkout/account?BackURL=' . urlencode('/checkout/account/orders'), (string) $response->getHeader('Location'));
    }

    public function testRegistrationCreatesCustomerAndLogsIn(): void
    {
        $this->get('checkout/account/register?BackURL=' . urlencode('/kasse'));
        $response = $this->submitForm('Form_RegisterForm', 'action_doRegister', [
            'FirstName' => 'Bernd',
            'Surname' => 'Buch',
            'Email' => 'bernd@example.org',
            'Password[_Password]' => self::PASSWORD,
            'Password[_ConfirmPassword]' => self::PASSWORD,
        ]);

        $member = Member::get()->filter('Email', 'bernd@example.org')->first();
        $this->assertNotNull($member);
        $this->assertTrue($member->isShopCustomer());
        $this->assertSame(0, $member->Groups()->filter('Code', 'administrators')->count());
        $this->assertStringEndsWith('/kasse', (string) $response->getHeader('Location'));
        $this->assertSame((int) $member->ID, (int) Security::getCurrentUser()?->ID);
    }

    public function testRegistrationRefusesTakenEmailAndWeakPassword(): void
    {
        $this->customer('vergeben@example.org');
        $this->get('checkout/account/register');
        $this->submitForm('Form_RegisterForm', 'action_doRegister', [
            'FirstName' => 'X', 'Surname' => 'Y', 'Email' => 'vergeben@example.org',
            'Password[_Password]' => self::PASSWORD, 'Password[_ConfirmPassword]' => self::PASSWORD,
        ]);
        $this->assertSame(1, Member::get()->filter('Email', 'vergeben@example.org')->count());
        $this->assertStringContainsString('gibt es schon ein Konto', $this->get('checkout/account/register')->getBody());

        // Tests run without the framework's password rules; use a strict one here.
        Member::set_password_validator(RulesPasswordValidator::create()->setMinLength(8));
        $this->submitForm('Form_RegisterForm', 'action_doRegister', [
            'FirstName' => 'X', 'Surname' => 'Y', 'Email' => 'neu@example.org',
            'Password[_Password]' => 'kurz', 'Password[_ConfirmPassword]' => 'kurz',
        ]);
        $this->assertFalse(Member::get()->filter('Email', 'neu@example.org')->exists());
        $this->assertNull(Security::getCurrentUser());
    }

    public function testLoginWithBackUrlOnSiteOnly(): void
    {
        $this->customer();
        $this->get('checkout/account?BackURL=' . urlencode('https://evil.example/'));
        $response = $this->submitForm('Form_LoginForm', 'action_doLogin', ['Email' => 'kunde@example.org', 'Password' => self::PASSWORD]);
        $this->assertStringEndsWith('/checkout/account', (string) $response->getHeader('Location'));
        $this->assertNotNull(Security::getCurrentUser());

        $this->post('checkout/account/logout', []);
        $this->assertNull(Security::getCurrentUser());
    }

    public function testWrongPasswordIsRejected(): void
    {
        $this->customer();
        $this->get('checkout/account');
        $this->submitForm('Form_LoginForm', 'action_doLogin', ['Email' => 'kunde@example.org', 'Password' => 'falsch-falsch']);
        $this->assertNull(Security::getCurrentUser());
    }

    public function testOrdersShowOnlyOwnPlacedOrders(): void
    {
        $me = $this->customer();
        $other = $this->customer('andere@example.org');
        $mine = $this->order($me);
        $this->order($me, Order::STATUS_CART);
        $theirs = $this->order($other);

        $this->logInAs($me);
        $body = $this->get('checkout/account/orders')->getBody();
        $this->assertStringContainsString($mine->OrderNumber, $body);
        $this->assertStringNotContainsString($theirs->OrderNumber, $body);
        $this->assertSame(1, substr_count($body, 'checkout/account/order/'));

        $this->assertSame(200, $this->get('checkout/account/order/' . $mine->ID)->getStatusCode());
        $this->assertSame(404, $this->get('checkout/account/order/' . $theirs->ID)->getStatusCode());
    }

    public function testAddressesAreSavedAndShippingCanBeRemoved(): void
    {
        $me = $this->customer();
        $this->logInAs($me);
        $this->get('checkout/account/addresses');
        $this->submitForm('Form_AddressForm', 'action_doSaveAddresses', [
            'BillingFirstName' => 'Erika', 'BillingSurname' => 'Muster', 'BillingStreet' => 'Weg 1',
            'BillingPostalCode' => '35037', 'BillingCity' => 'Marburg',
            'SeparateShipping' => '1',
            'ShippingFirstName' => 'Max', 'ShippingSurname' => 'Muster', 'ShippingStreet' => 'Markt 2',
            'ShippingPostalCode' => '34117', 'ShippingCity' => 'Kassel',
        ]);
        $me = Member::get()->byID($me->ID);
        $this->assertSame('Marburg', $me->BillingAddress()->City);
        $this->assertSame('Kassel', $me->ShippingAddress()->City);

        // Post directly: the rendered form has the shipping checkbox ticked now.
        $this->post('checkout/account/AddressForm', [
            'BillingFirstName' => 'Erika', 'BillingSurname' => 'Muster', 'BillingStreet' => 'Weg 3',
            'BillingPostalCode' => '35037', 'BillingCity' => 'Marburg', 'BillingCountry' => 'DE',
            'action_doSaveAddresses' => '1',
        ]);
        $me = Member::get()->byID($me->ID);
        $this->assertSame('Weg 3', $me->BillingAddress()->Street);
        $this->assertSame(0, (int) $me->ShippingAddressID);
        $this->assertSame(1, Address::get()->count());
    }

    public function testChangingEmailNeedsThePassword(): void
    {
        $me = $this->customer();
        $this->logInAs($me);
        $this->get('checkout/account/profile');
        $this->submitForm('Form_ProfileForm', 'action_doSaveProfile', ['FirstName' => 'Erika', 'Surname' => 'Neu', 'Email' => 'neu@example.org', 'CurrentPassword' => 'falsch']);
        $this->assertSame('kunde@example.org', Member::get()->byID($me->ID)->Email);

        $this->get('checkout/account/profile');
        $this->submitForm('Form_ProfileForm', 'action_doSaveProfile', ['FirstName' => 'Erika', 'Surname' => 'Neu', 'Email' => 'neu@example.org', 'CurrentPassword' => self::PASSWORD]);
        $me = Member::get()->byID($me->ID);
        $this->assertSame('neu@example.org', $me->Email);
        $this->assertSame('Neu', $me->Surname);
    }

    public function testFirstOrderAddressesBecomeTheCustomersAddresses(): void
    {
        $me = $this->customer();
        $billing = Address::create(['FirstName' => 'Erika', 'Surname' => 'Muster', 'City' => 'Marburg']);
        $billing->write();
        $order = $this->order($me);
        $order->BillingAddressID = $billing->ID;
        $order->write();

        CustomerService::singleton()->rememberAddresses($order);
        $me = Member::get()->byID($me->ID);
        $this->assertSame('Marburg', $me->BillingAddress()->City);
        $this->assertNotSame((int) $billing->ID, (int) $me->BillingAddressID, 'the member gets a copy');

        // A later order does not overwrite what the customer keeps in the account.
        $other = Address::create(['City' => 'Kassel']);
        $other->write();
        $order2 = $this->order($me);
        $order2->BillingAddressID = $other->ID;
        $order2->write();
        CustomerService::singleton()->rememberAddresses($order2);
        $this->assertSame('Marburg', Member::get()->byID($me->ID)->BillingAddress()->City);
    }
}
