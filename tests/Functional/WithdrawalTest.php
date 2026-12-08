<?php

namespace Atwx\Checkout\Tests\Functional;

use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\Withdrawal;
use Atwx\Checkout\Page\WithdrawalFormPage;
use Atwx\Checkout\Service\CustomerService;
use Atwx\Checkout\Service\OrderMailer;
use Atwx\Checkout\Service\WithdrawalService;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\ORM\FieldType\DBDatetime;

/**
 * The withdrawal function at /checkout/withdraw (standalone, no WithdrawalFormPage).
 */
class WithdrawalTest extends FunctionalTest
{
    protected $usesDatabase = true;

    protected $autoFollowRedirection = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logOut();
        OrderMailer::config()->set('shop_email', 'shop@example.org');
        if (class_exists(WithdrawalFormPage::class)) {
            foreach (WithdrawalFormPage::get() as $page) {
                $page->doArchive();
            }
        }
        DBDatetime::set_mock_now('2026-12-08 14:35:00');
    }

    protected function tearDown(): void
    {
        DBDatetime::clear_mock_now();
        parent::tearDown();
    }

    private function order(string $email = 'kunde@example.org', int $memberId = 0): Order
    {
        $order = Order::create([
            'Status' => 'pending',
            'OrderNumber' => 'ORD-2026-' . random_int(10000, 99999),
            'CustomerEmail' => $email,
            'MemberID' => $memberId,
            'PlacedAt' => '2026-12-01 10:00:00',
            'TotalAmount' => 25,
        ]);
        $order->write();
        return $order;
    }

    public function testGuestDeclaresWithdrawalAndGetsReceipt(): void
    {
        $order = $this->order();
        $body = $this->get('checkout/withdraw')->getBody();
        $this->assertStringContainsString('Vertrag widerrufen', $body);
        $this->assertStringContainsString('Widerruf bestätigen', $body);

        $response = $this->submitForm('Form_WithdrawalForm', 'action_doWithdraw', [
            'Name' => 'Erika Muster',
            'Email' => 'KUNDE@example.org',
            'OrderNumber' => $order->OrderNumber,
        ]);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringContainsString('checkout/withdraw/received', (string) $response->getHeader('Location'));

        $withdrawal = Withdrawal::get()->first();
        $this->assertNotNull($withdrawal);
        $this->assertSame($order->ID, (int) $withdrawal->OrderID, 'matched by order number and email');
        $this->assertSame('2026-12-08 14:35:00', $withdrawal->ReceivedAt);
        $this->assertTrue((bool) $withdrawal->ReceiptSent);

        $receipt = $this->findEmail('KUNDE@example.org');
        $this->assertNotNull($receipt, 'acknowledgment of receipt sent');
        $this->assertStringContainsString('08.12.2026', $receipt['Content']);
        $this->assertStringContainsString('14:35', $receipt['Content']);
        $this->assertStringContainsString($order->OrderNumber, $receipt['Content']);
        $this->assertNotNull($this->findEmail('shop@example.org'), 'shop notified');

        $page = $this->get('checkout/withdraw/received')->getBody();
        $this->assertStringContainsString('08.12.2026 um 14:35 Uhr', $page);
        $this->assertStringContainsString('die ganze Bestellung', $page);
    }

    public function testOnlyNameEmailAndOrderNumberAreRequired(): void
    {
        $this->get('checkout/withdraw');
        $this->submitForm('Form_WithdrawalForm', 'action_doWithdraw', ['Name' => '', 'Email' => 'x@example.org', 'OrderNumber' => '']);
        $this->assertSame(0, Withdrawal::get()->count());

        $withdrawal = WithdrawalService::singleton()->declare(['Name' => 'A', 'Email' => 'kein-mail', 'OrderNumber' => '1'], null, $result);
        $this->assertNull($withdrawal);
        $this->assertFalse($result->isValid());
    }

    public function testUnknownOrderIsAcceptedButNotMatched(): void
    {
        $order = $this->order('jemand@example.org');
        $withdrawal = WithdrawalService::singleton()->declare([
            'Name' => 'Erika Muster',
            'Email' => 'andere@example.org',
            'OrderNumber' => $order->OrderNumber,
            'Items' => 'Nr. 71',
        ]);
        $this->assertNotNull($withdrawal, 'the declaration is never refused');
        $this->assertSame(0, (int) $withdrawal->OrderID, 'another customer\'s order is not linked');
        $this->assertSame('Teilweise', $withdrawal->ScopeLabel());
    }

    public function testSignedInCustomerGetsTheOrderPrefilled(): void
    {
        $member = CustomerService::singleton()->register([
            'Email' => 'konto@example.org',
            'FirstName' => 'Bernd',
            'Surname' => 'Buch',
            'Password' => 'Archiv-Marburg-2026!',
        ]);
        $order = $this->order('konto@example.org', $member->ID);
        $this->logInAs($member);

        $body = $this->get('checkout/withdraw?order=' . urlencode($order->OrderNumber))->getBody();
        $this->assertStringContainsString('value="Bernd Buch"', $body);
        $this->assertStringContainsString('value="konto@example.org"', $body);
        $this->assertStringContainsString('value="' . $order->OrderNumber . '"', $body);

        $account = $this->get('checkout/account/order/' . $order->ID)->getBody();
        $this->assertStringContainsString('checkout/withdraw?order=' . urlencode($order->OrderNumber), $account);
    }
}
