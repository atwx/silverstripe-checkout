<?php

namespace Atwx\Checkout\Service;

use Atwx\Checkout\Extension\StockExtension;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\OrderItem;
use Atwx\Checkout\Model\Withdrawal;
use InvalidArgumentException;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\Versioned\Versioned;

/**
 * Books stock for orders (see StockExtension and StockOrderExtension):
 * - deduct(): when the order is placed. Each line is a conditional UPDATE
 *   ("Stock >= quantity"), so concurrent orders cannot oversell; the caller
 *   runs it inside the placement transaction, so a failing line rolls back.
 * - restore(): when the order is cancelled, or staff set a processing status
 *   listed in restock_processing_statuses.
 *
 * Order.StockDeducted records the state, so neither runs twice.
 *
 * With item cancellation (Withdrawal.item_cancellation) the copies cancelled on a
 * withdrawal go back into stock once a withdrawal of the order is processed, and
 * while the order holds its stock. OrderItem.RestockedQuantity records how many
 * are back, so every change only books the difference (syncCancelled()), and
 * restore()/deduct() leave out what is already back.
 */
class StockService
{
    use Injectable;
    use Configurable;

    /** Processing statuses that put the stock back (and taking the order out of them deducts again). */
    private static array $restock_processing_statuses = ['cancelled'];

    /**
     * @throws InvalidArgumentException if a line is not in stock any more
     */
    public function deduct(Order $order, bool $allowNegative = false): void
    {
        if ($order->StockDeducted) {
            return;
        }
        // Taken out of "cancelled" again: the copies cancelled on a processed withdrawal stay in stock.
        $keep = [];
        foreach ($order->Items() as $item) {
            $keep[$item->ID] = $this->cancelledInStock($item);
        }
        foreach ($this->trackedLines($order) as [$purchasable, $quantity, $item]) {
            $quantity -= $keep[$item->ID] ?? 0;
            if ($quantity <= 0) {
                continue;
            }
            $ok = $this->change($purchasable, -$quantity, $allowNegative);
            if (!$ok) {
                throw new InvalidArgumentException(_t(
                    self::class . '.OutOfStock',
                    '„{title}“ ist nicht mehr in der gewünschten Menge vorrätig. Bitte prüfen Sie Ihren Warenkorb.',
                    ['title' => $purchasable->getTitle()]
                ));
            }
        }
        $order->StockDeducted = true;
        foreach ($order->Items() as $item) {
            $this->storeRestocked($item, $keep[$item->ID] ?? 0);
        }
    }

    public function restore(Order $order): void
    {
        if (!$order->StockDeducted) {
            return;
        }
        foreach ($this->trackedLines($order) as [$purchasable, $quantity, $item]) {
            // Copies already back because of a cancellation are not booked twice.
            $quantity -= max(0, (int) $item->RestockedQuantity);
            if ($quantity > 0) {
                $this->change($purchasable, $quantity, true);
            }
        }
        $order->StockDeducted = false;
        foreach ($order->Items() as $item) {
            $this->storeRestocked($item, 0);
        }
    }

    public function isRestockStatus(?string $processingStatus): bool
    {
        return in_array((string) $processingStatus, (array) static::config()->get('restock_processing_statuses'), true);
    }

    /**
     * Copies of the item that are back in stock because of a cancellation while
     * the order holds its stock: the cancelled ones, once a withdrawal of the order
     * is processed (only with Withdrawal.item_cancellation).
     */
    public function cancelledInStock(OrderItem $item): int
    {
        if (!Withdrawal::itemCancellationEnabled() || (int) $item->CancelledQuantity <= 0 || !$item->OrderID) {
            return 0;
        }
        $processed = Withdrawal::get()->filter(['OrderID' => $item->OrderID, 'Processed' => true])->exists();
        return $processed ? min((int) $item->CancelledQuantity, (int) $item->Quantity) : 0;
    }

    /**
     * Book the difference between what should be back in stock because of the
     * cancellation and what is (after the cancelled quantity, "processed" on a
     * withdrawal or the order's stock changed).
     */
    public function syncCancelled(OrderItem $item): void
    {
        $order = $item->Order();
        $target = $order->exists() && $order->StockDeducted ? $this->cancelledInStock($item) : 0;
        $delta = $target - (int) $item->RestockedQuantity;
        if ($delta === 0) {
            return;
        }
        $purchasable = $item->getLivePurchasable();
        if ($purchasable && $purchasable->hasExtension(StockExtension::class) && $purchasable->TrackStock) {
            $this->change($purchasable, $delta, true);
        }
        $this->storeRestocked($item, $target);
    }

    /** Store RestockedQuantity without write() (called from write hooks). */
    private function storeRestocked(OrderItem $item, int $restocked): void
    {
        if ((int) $item->RestockedQuantity === $restocked) {
            return;
        }
        $item->RestockedQuantity = $restocked;
        $table = DataObject::getSchema()->tableForField(OrderItem::class, 'RestockedQuantity');
        DB::prepared_query("UPDATE \"{$table}\" SET \"RestockedQuantity\" = ? WHERE \"ID\" = ?", [$restocked, $item->ID]);
    }

    /**
     * @return array<int, array{0: DataObject, 1: int, 2: OrderItem}>
     */
    private function trackedLines(Order $order): array
    {
        $lines = [];
        foreach ($order->Items() as $item) {
            $purchasable = $item->getLivePurchasable();
            if ($purchasable && $purchasable->hasExtension(StockExtension::class) && $purchasable->TrackStock) {
                $lines[] = [$purchasable, (int) $item->Quantity, $item];
            }
        }
        return $lines;
    }

    /** Change the stock in the database (both stages for versioned purchasables). */
    private function change(DataObject $purchasable, int $delta, bool $allowNegative): bool
    {
        $table = DataObject::getSchema()->tableForField($purchasable::class, 'Stock');
        $sql = "UPDATE \"{$table}\" SET \"Stock\" = \"Stock\" + ? WHERE \"ID\" = ?";
        $params = [$delta, $purchasable->ID];
        if (!$allowNegative && $delta < 0) {
            $sql .= ' AND "Stock" >= ?';
            $params[] = -$delta;
        }
        DB::prepared_query($sql, $params);
        if (DB::affected_rows() < 1) {
            return false;
        }
        if ($purchasable->hasExtension(Versioned::class) && $purchasable->hasStages()) {
            DB::prepared_query("UPDATE \"{$table}_Live\" SET \"Stock\" = \"Stock\" + ? WHERE \"ID\" = ?", [$delta, $purchasable->ID]);
        }
        $purchasable->Stock = (int) $purchasable->Stock + $delta;
        return true;
    }
}
