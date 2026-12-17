<?php

namespace Atwx\Checkout\Tests\Unit;

use Atwx\Checkout\Adjustment\WeightShippingCalculator;
use Atwx\Checkout\Admin\CheckoutAdmin;
use Atwx\Checkout\Extension\PurchasableExtension;
use Atwx\Checkout\Model\CheckoutSettings;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\OrderItem;
use Atwx\Checkout\Model\ShippingRate;
use Atwx\Checkout\Service\OrderMailer;
use Atwx\Checkout\Tests\Fixture\TestPurchasable;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\FieldType\DBDatetime;

class CheckoutSettingsTest extends SapphireTest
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
        CheckoutSettings::reset();
        // Weight steps without regions (a project may have switched regions on).
        Config::modify()->set(\Atwx\Checkout\Model\ShippingZone::class, 'enabled', false);
        CheckoutSettings::get()->removeAll();
    }

    protected function tearDown(): void
    {
        CheckoutSettings::reset();
        DBDatetime::clear_mock_now();
        parent::tearDown();
    }

    private function settings(array $data): CheckoutSettings
    {
        $settings = CheckoutSettings::current();
        $settings->update($data);
        $settings->write();
        return $settings;
    }

    public function testCurrentCreatesOneRecordAndKeepsIt(): void
    {
        $settings = CheckoutSettings::current();
        $this->assertTrue($settings->isInDB());
        CheckoutSettings::reset();
        $this->assertSame($settings->ID, CheckoutSettings::current()->ID);
        $this->assertSame(1, CheckoutSettings::get()->count());
        $this->assertFalse($settings->canCreate());
        $this->assertFalse($settings->canDelete());
    }

    public function testShopEmailsAreSplitAndValidated(): void
    {
        $this->assertSame(['a@example.org', 'b@example.org'], CheckoutSettings::splitEmails(' a@example.org, b@example.org; '));

        $settings = CheckoutSettings::current();
        $settings->ShopEmail = 'a@example.org, kein-mail';
        $this->assertFalse($settings->validate()->isValid());
        $settings->ShopEmail = 'a@example.org';
        $settings->PackagingWeightGrams = -1;
        $this->assertFalse($settings->validate()->isValid());
        $settings->PackagingWeightGrams = 0;
        $settings->ShippingPauseFrom = '2026-12-20';
        $settings->ShippingResumesOn = '2026-12-20';
        $this->assertFalse($settings->validate()->isValid(), 'shipping must resume after the notice starts');
        $settings->ShippingResumesOn = '2027-01-08';
        $this->assertTrue($settings->validate()->isValid());
    }

    public function testShippingNoticeShowsWithinThePause(): void
    {
        $settings = $this->settings([
            'ShippingPauseFrom' => '2026-12-15',
            'ShippingResumesOn' => '2027-01-08',
            'ShippingPauseMessage' => 'Versand ab {date}.',
        ]);

        DBDatetime::set_mock_now('2026-12-14 12:00:00');
        $this->assertNull($settings->ShippingNotice(), 'before the notice starts');

        DBDatetime::set_mock_now('2026-12-15 08:00:00');
        $this->assertSame('Versand ab 08.01.2027.', (string) $settings->ShippingNotice()?->getValue());

        DBDatetime::set_mock_now('2027-01-08 00:01:00');
        $this->assertNull($settings->ShippingNotice(), 'shipping has resumed');

        $settings->ShippingPauseFrom = null;
        $settings->ShippingPauseMessage = '';
        DBDatetime::set_mock_now('2026-12-01 12:00:00');
        $this->assertStringContainsString('08.01.2027', (string) $settings->ShippingNotice()?->getValue(), 'default message, right away');

        $settings->ShippingResumesOn = null;
        $this->assertNull($settings->ShippingNotice(), 'no pause');
    }

    public function testOrderMailsGoToTheAddressesOfTheSettings(): void
    {
        Config::modify()->set(OrderMailer::class, 'shop_email', 'config@example.org');
        $order = Order::create(['Status' => 'completed', 'OrderNumber' => 'ORD-1', 'CustomerName' => 'Erika', 'CustomerEmail' => 'kunde@example.org']);
        $order->write();

        OrderMailer::singleton()->sendNotification($order);
        $this->assertEmailSent('config@example.org');

        $this->clearEmails();
        $this->settings(['ShopEmail' => 'a@example.org, b@example.org', 'ShopEmailFrom' => 'shop@example.org']);
        OrderMailer::singleton()->sendNotification($order);
        $this->assertNull($this->findEmail('config@example.org'));
        // One mail to both addresses, from the sender of the settings
        $this->assertNotNull($this->findEmail('/a@example\.org.*b@example\.org/', '/shop@example\.org/'));
    }

    public function testPackagingWeightIsAddedOnce(): void
    {
        ShippingRate::create(['MaxWeight' => 500, 'Price' => 2.50])->write();
        ShippingRate::create(['MaxWeight' => 1000, 'Price' => 4.50])->write();
        $book = TestPurchasable::create(['Title' => 'Buch', 'Price' => 10, 'Weight' => 450]);
        $book->write();
        $cart = Order::create(['Status' => Order::STATUS_CART]);
        $cart->write();
        OrderItem::create(['OrderID' => $cart->ID, 'Quantity' => 1, 'PriceSnapshot' => 10, 'TitleSnapshot' => 'Buch', 'PurchasableClass' => TestPurchasable::class, 'PurchasableID' => $book->ID])->write();

        $calculator = WeightShippingCalculator::create();
        $this->assertSame(2.50, (float) $calculator->calculate($cart, [])[0]->Amount, 'without packaging');

        $this->settings(['PackagingWeightGrams' => 120]);
        $this->assertSame(4.50, (float) $calculator->calculate($cart, [])[0]->Amount, '450 g + 120 g packaging');
    }

    public function testSettingsTabIsOptIn(): void
    {
        Config::modify()->set(CheckoutAdmin::class, 'show_settings', false);
        $this->assertArrayNotHasKey('settings', CheckoutAdmin::singleton()->getManagedModels());

        Config::modify()->set(CheckoutAdmin::class, 'show_settings', true);
        $models = CheckoutAdmin::singleton()->getManagedModels();
        $this->assertSame(CheckoutSettings::class, $models['settings']['dataClass']);
        $this->assertSame('settings', array_key_last($models));
    }
}
