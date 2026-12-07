<?php

namespace Atwx\Checkout\Service;

use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\OrderItem;
use InvalidArgumentException;
use NumberFormatter;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\i18n\i18n;

/**
 * Creates orders from purchasables or carts and assigns human-readable order numbers.
 * Fires onOrderPlaced on the order once it is placed (has a number, is pending).
 */
class OrderService
{
    use Injectable;
    use Configurable;

    private static string $order_number_format = 'ORD-{year}-{seq:05}';
    private static string $currency = 'EUR';

    /**
     * Create an order directly from a set of purchasables (each carrying
     * PurchasableExtension), without going through a Cart.
     *
     * @param array<DataObject>     $purchasables
     * @param array<string, mixed>  $customerData  Email, Name (+ optional MemberID)
     * @param array<int, int>       $quantities    optional, keyed by purchasable index
     */
    public function createDirect(array $purchasables, array $customerData, array $quantities = []): Order
    {
        $order = Order::create();
        $order->CustomerEmail = $customerData['Email'] ?? '';
        $order->CustomerName = $customerData['Name'] ?? '';
        if (!empty($customerData['MemberID'])) {
            $order->MemberID = (int) $customerData['MemberID'];
        }
        $order->Currency = self::config()->get('currency');
        $order->Status = 'pending';
        $order->PlacedAt = DBDatetime::now()->Rfc2822();
        $order->OrderNumber = $this->generateOrderNumber();
        $order->write();

        $total = 0.0;
        foreach (array_values($purchasables) as $i => $purchasable) {
            $qty = max(1, (int) ($quantities[$i] ?? 1));
            $item = OrderItem::create();
            $item->OrderID = $order->ID;
            $item->Quantity = $qty;
            $this->snapshot($item, $purchasable);
            $item->PurchasableID = $purchasable->ID;
            $item->PurchasableClass = $purchasable->ClassName;
            $item->write();
            $total += $item->getSubtotal();
        }

        $order->TotalAmount = $total;
        $order->write();
        $order->extend('onOrderPlaced');

        return $order;
    }

    /**
     * Turn a cart into a placed order: refresh the item snapshots one last time,
     * store the customer, assign the order number and move it to 'pending'.
     * Payment (or the invoice gateway) takes it from there.
     *
     * @param array<string, mixed> $customerData Email, Name (+ optional MemberID)
     */
    public function placeCart(Order $cart, array $customerData): Order
    {
        if (!$cart->isCart()) {
            throw new InvalidArgumentException('Only an order in status "cart" can be placed.');
        }
        CartService::singleton()->recalculate($cart);
        if (!$cart->Items()->exists()) {
            throw new InvalidArgumentException('An empty cart cannot be placed.');
        }

        DB::get_conn()->withTransaction(function () use ($cart, $customerData) {
            // Last veto before the cart becomes an order, e.g. stock (StockOrderExtension);
            // an exception rolls back what the hook booked.
            $cart->extend('onBeforeOrderPlaced');
            $cart->CustomerEmail = $customerData['Email'] ?? $cart->CustomerEmail;
            $cart->CustomerName = $customerData['Name'] ?? $cart->CustomerName;
            if (!empty($customerData['MemberID'])) {
                $cart->MemberID = (int) $customerData['MemberID'];
            }
            $cart->Currency = $cart->Currency ?: self::config()->get('currency');
            $cart->PlacedAt = DBDatetime::now()->Rfc2822();
            $cart->OrderNumber = $this->generateOrderNumber();
            $cart->Status = 'pending';
            $cart->write();
        }, function () use ($cart) {
            // The transaction rolled back: keep the in-memory object a cart, too.
            $cart->Status = Order::STATUS_CART;
            $cart->OrderNumber = null;
            $cart->PlacedAt = null;
            $cart->StockDeducted = false;
        });
        $cart->extend('onOrderPlaced');

        return $cart;
    }

    /**
     * Copy the purchasable's current title and price onto an item (not written).
     */
    public function snapshot(OrderItem $item, DataObject $purchasable): void
    {
        $item->PriceSnapshot = (float) $purchasable->Price;
        $item->TitleSnapshot = $purchasable->hasMethod('getPurchasableTitle')
            ? $purchasable->getPurchasableTitle()
            : (string) $purchasable->getTitle();
    }

    /**
     * Format an amount in the configured (or given) currency for the current locale,
     * e.g. "25,00 €" for de_DE.
     */
    public static function formatAmount(float $amount, ?string $currency = null): string
    {
        $currency = $currency ?: (string) self::config()->get('currency');
        $formatter = new NumberFormatter(i18n::get_locale(), NumberFormatter::CURRENCY);
        $formatted = $formatter->formatCurrency($amount, $currency);
        return $formatted === false ? number_format($amount, 2) . ' ' . $currency : $formatted;
    }

    public function generateOrderNumber(): string
    {
        $year = (int) DBDatetime::now()->Year();
        // Carts have no PlacedAt, so they do not consume order numbers.
        $seq = Order::get()
            ->filter(['PlacedAt:GreaterThanOrEqual' => $year . '-01-01 00:00:00'])
            ->count() + 1;

        $format = self::config()->get('order_number_format');
        return preg_replace_callback('/\{(\w+)(?::(\d+))?\}/', function ($m) use ($year, $seq) {
            return match ($m[1]) {
                'year' => (string) $year,
                'seq' => isset($m[2]) ? str_pad((string) $seq, (int) $m[2], '0', STR_PAD_LEFT) : (string) $seq,
                default => $m[0],
            };
        }, $format);
    }
}
