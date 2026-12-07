<?php

namespace Atwx\Checkout\Extension;

use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Service\StockService;
use SilverStripe\Core\Extension;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;

/**
 * Connects orders to StockService: deducts on placement, restores on
 * cancellation and on the restock processing statuses ("Storniert").
 *
 * @property bool $StockDeducted
 * @extends Extension<Order&static>
 */
class StockOrderExtension extends Extension
{
    private static array $db = [
        'StockDeducted' => 'Boolean',
    ];

    public function updateCMSFields(\SilverStripe\Forms\FieldList $fields): void
    {
        $fields->removeByName('StockDeducted');
    }

    /** Inside the placement transaction; an exception aborts the placement. */
    public function onBeforeOrderPlaced(): void
    {
        StockService::singleton()->deduct($this->getOwner());
    }

    public function onOrderCancelled(): void
    {
        $order = $this->getOwner();
        StockService::singleton()->restore($order);
        $this->saveFlag();
    }

    public function onProcessingStatusChange(?string $old, string $new): void
    {
        $order = $this->getOwner();
        $stock = StockService::singleton();
        if ($stock->isRestockStatus($new) && !$stock->isRestockStatus($old)) {
            $stock->restore($order);
        } elseif ($stock->isRestockStatus($old) && !$stock->isRestockStatus($new)) {
            // Taken out of "cancelled" again: the goods go out after all.
            $stock->deduct($order, true);
        } else {
            return;
        }
        $this->saveFlag();
    }

    /**
     * Store StockDeducted without write(): these hooks run inside onAfterWrite,
     * where a nested write would fire the processing status hook again.
     */
    private function saveFlag(): void
    {
        $order = $this->getOwner();
        $table = DataObject::getSchema()->tableForField(Order::class, 'StockDeducted');
        DB::prepared_query(
            "UPDATE \"{$table}\" SET \"StockDeducted\" = ? WHERE \"ID\" = ?",
            [$order->StockDeducted ? 1 : 0, $order->ID]
        );
    }
}
