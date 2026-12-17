<?php

namespace Atwx\Checkout\Tests\Unit;

use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Tests\Fixture\OrderHookSpyExtension;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;

class ProcessingStatusTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected static $required_extensions = [
        Order::class => [OrderHookSpyExtension::class],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        OrderHookSpyExtension::reset();
    }

    public function testDefaultListAndProjectOverride(): void
    {
        // Keys from the default list, labels translated (lang/)
        $this->assertSame(array_keys(Order::DEFAULT_PROCESSING_STATUSES), array_keys(Order::getProcessingStatuses()));

        Config::modify()->set(Order::class, 'processing_statuses', ['open' => 'Offen', 'done' => 'Erledigt']);
        $this->assertSame(['open' => 'Offen', 'done' => 'Erledigt'], Order::getProcessingStatuses());
    }

    public function testCompletionSetsDefaultProcessingStatus(): void
    {
        $order = Order::create(['Status' => 'pending']);
        $order->write();
        $order->markAsCompleted();

        $this->assertSame('new', Order::get()->byID($order->ID)->ProcessingStatus);
        $this->assertSame('Neu', $order->getProcessingStatusLabel());
    }

    public function testChangeHookFiresOnTransitionsOnly(): void
    {
        $order = Order::create(['Status' => 'pending']);
        $order->write();
        $order->markAsCompleted();
        $order->write(); // persists the in-memory initial status: no change event
        $this->assertSame([], OrderHookSpyExtension::$processingChanges);

        $order->ProcessingStatus = 'shipped';
        $order->write();
        $this->assertSame([['new', 'shipped']], OrderHookSpyExtension::$processingChanges);
    }

    public function testCmsFieldsOfferProcessingStatusAndLockLifecycle(): void
    {
        Order::config()->set('hide_payments', false);
        $fields = Order::create(['Status' => 'pending'])->getCMSFields();
        $this->assertSame(Order::getProcessingStatuses(), $fields->dataFieldByName('ProcessingStatus')->getSource());
        $this->assertNull($fields->dataFieldByName('Status'));
        $this->assertTrue($fields->dataFieldByName('StatusLabel')->isReadonly());
        $this->assertSame(Order::getStatuses()['pending'], $fields->dataFieldByName('StatusLabel')->getValue());
    }

    public function testHiddenPaymentsLeaveOutStatusAndPayments(): void
    {
        Order::config()->set('hide_payments', true);
        $fields = Order::create()->getCMSFields();
        $this->assertNull($fields->dataFieldByName('StatusLabel'));
        $this->assertNull($fields->dataFieldByName('Payments'));
        $this->assertNull($fields->dataFieldByName('CompletedAt'));
        $this->assertArrayNotHasKey('StatusLabel', Order::singleton()->summaryFields());
        $this->assertArrayNotHasKey('Status', Order::singleton()->searchableFields());
    }
}
