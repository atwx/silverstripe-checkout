<?php

namespace Atwx\Checkout\Service;

use Atwx\Checkout\Extension\StockExtension;
use Atwx\Checkout\Model\Order;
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
        foreach ($this->trackedLines($order) as [$purchasable, $quantity]) {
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
    }

    public function restore(Order $order): void
    {
        if (!$order->StockDeducted) {
            return;
        }
        foreach ($this->trackedLines($order) as [$purchasable, $quantity]) {
            $this->change($purchasable, $quantity, true);
        }
        $order->StockDeducted = false;
    }

    public function isRestockStatus(?string $processingStatus): bool
    {
        return in_array((string) $processingStatus, (array) static::config()->get('restock_processing_statuses'), true);
    }

    /**
     * @return array<int, array{0: DataObject, 1: int}>
     */
    private function trackedLines(Order $order): array
    {
        $lines = [];
        foreach ($order->Items() as $item) {
            $purchasable = $item->getLivePurchasable();
            if ($purchasable && $purchasable->hasExtension(StockExtension::class) && $purchasable->TrackStock) {
                $lines[] = [$purchasable, (int) $item->Quantity];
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
