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
        $this->assertSame(Order::DEFAULT_PROCESSING_STATUSES, Order::getProcessingStatuses());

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
        $fields = Order::create()->getCMSFields();
        $this->assertSame(Order::getProcessingStatuses(), $fields->dataFieldByName('ProcessingStatus')->getSource());
        $this->assertTrue($fields->dataFieldByName('Status')->isReadonly());
    }
}
