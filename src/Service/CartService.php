<?php

namespace Atwx\Checkout\Service;

use Atwx\Checkout\Adjustment\AdjustmentCalculator;
use Atwx\Checkout\Adjustment\DiscountCalculator;
use Atwx\Checkout\Extension\PurchasableExtension;
use Atwx\Checkout\Model\Discount;
use Atwx\Checkout\Model\Address;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\OrderAdjustment;
use Atwx\Checkout\Model\OrderItem;
use InvalidArgumentException;
use SilverStripe\Control\Controller;
use SilverStripe\Control\Cookie;
use SilverStripe\Control\Session;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Extensible;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

/**
 * The current visitor's cart. A cart is an Order in Status 'cart'; its ID is
 * kept in the session. For a logged-in member the cart is also linked to the
 * member, so it follows them across devices; a guest cart is adopted (or merged
 * into the member's existing cart) on login.
 *
 * Besides the session, a readable cookie (cookie_name) holds the item count.
 * Front-end scripts use it to skip the cart request for visitors without a
 * cart, so pages stay cacheable.
 *
 * The total is the items plus the adjustment lines (shipping, discounts) that
 * the adjustment_calculators compute, in the configured order:
 *
 *   Atwx\Checkout\Service\CartService:
 *     adjustment_calculators:
 *       discount: Atwx\Checkout\Adjustment\DiscountCalculator
 *       shipping: Atwx\Checkout\Adjustment\WeightShippingCalculator
 *       shipping: null        # in a project: switch one off
 *
 * Hooks (on the cart Order): onCartCreated, onCartChanged, updateCartTotal(&$total)
 * Hooks (on the purchasable): updateCanAddToCart(&$can, $quantity, $cart)
 * Hooks (on this service, as an Extension of CartService):
 *   updateApplyDiscountCode(&$handled, &$notice, $cart, $code, $data): set
 *   $handled to take over a code, e.g. one marked by a field of the discount form
 *   ($data: the posted form); throw InvalidArgumentException to refuse it.
 */
class CartService
{
    use Injectable;
    use Configurable;
    use Extensible;

    private static string $session_key = 'Atwx\Checkout.CartID';

    private static string $cookie_name = 'checkout_cart';

    /** Upper bound per line; apps can lower it per purchasable via updateCanAddToCart. */
    private static int $max_quantity = 99;

    /** name => AdjustmentCalculator class (or Injector service); null switches one off. */
    private static array $adjustment_calculators = [];

    private ?Session $session = null;

    public function setSession(?Session $session): static
    {
        $this->session = $session;
        return $this;
    }

    public function getSession(): ?Session
    {
        if ($this->session) {
            return $this->session;
        }
        $request = Controller::curr()?->getRequest();
        return $request && $request->hasSession() ? $request->getSession() : null;
    }

    /**
     * The visitor's cart, or null if there is none (and $create is false).
     * Never creates a session just to look.
     */
    public function current(bool $create = false): ?Order
    {
        $member = Security::getCurrentUser();
        $cart = $this->sessionCart($member);

        if ($member) {
            $memberCart = $this->memberCart($member, $cart);
            if ($cart && !$cart->MemberID) {
                // Guest cart of a visitor who just logged in.
                if ($memberCart) {
                    $this->merge($cart, $memberCart);
                    $cart = $memberCart;
                } else {
                    $cart->MemberID = $member->ID;
                    $cart->CustomerEmail = $cart->CustomerEmail ?: (string) $member->Email;
                    $cart->write();
                }
            } elseif (!$cart) {
                $cart = $memberCart;
            }
        }

        if (!$cart && $create) {
            $cart = Order::create();
            $cart->Status = Order::STATUS_CART;
            $cart->Currency = (string) OrderService::config()->get('currency');
            if ($member) {
                $cart->MemberID = $member->ID;
                $cart->CustomerEmail = (string) $member->Email;
            }
            $cart->write();
            $cart->extend('onCartCreated');
        }

        if ($cart) {
            $this->remember($cart);
        }
        return $cart;
    }

    /**
     * Add a purchasable to the current cart (creating the cart if needed).
     * An existing line for the same purchasable is increased instead.
     *
     * @throws InvalidArgumentException if the purchasable cannot be added
     */
    public function add(DataObject $purchasable, int $quantity = 1): OrderItem
    {
        if (!$purchasable->hasExtension(PurchasableExtension::class)) {
            throw new InvalidArgumentException('Not a purchasable.');
        }
        $quantity = max(1, $quantity);
        $cart = $this->current(true);

        $item = $cart->Items()->filter([
            'PurchasableClass' => $purchasable->ClassName,
            'PurchasableID' => $purchasable->ID,
        ])->first();
        $newQuantity = min((int) ($item?->Quantity ?? 0) + $quantity, $this->maxQuantity());
        $this->assertAvailable($purchasable, $newQuantity);

        if (!$this->canAdd($purchasable, $newQuantity, $cart)) {
            throw new InvalidArgumentException(
                _t(self::class . '.CannotAdd', 'Dieser Artikel kann nicht in den Warenkorb gelegt werden.')
            );
        }

        if (!$item) {
            $item = OrderItem::create();
            $item->OrderID = $cart->ID;
            $item->PurchasableClass = $purchasable->ClassName;
            $item->PurchasableID = $purchasable->ID;
        }
        $item->Quantity = $newQuantity;
        OrderService::singleton()->snapshot($item, $purchasable);
        $item->write();

        $this->changed($cart);
        return $item;
    }

    /**
     * Set the quantity of a line in the current cart; 0 removes it.
     * Quantities the purchasable does not allow are rejected.
     */
    public function setQuantity(int $itemID, int $quantity): void
    {
        $cart = $this->current();
        $item = $cart?->Items()->byID($itemID);
        if (!$item) {
            return;
        }
        if ($quantity <= 0) {
            $item->delete();
        } else {
            $quantity = min($quantity, $this->maxQuantity());
            $purchasable = $item->getLivePurchasable();
            if ($purchasable) {
                $this->assertAvailable($purchasable, $quantity);
            }
            if (!$purchasable || !$this->canAdd($purchasable, $quantity, $cart)) {
                throw new InvalidArgumentException(
                    _t(self::class . '.CannotChangeQuantity', 'Diese Menge ist nicht verfügbar.')
                );
            }
            $item->Quantity = $quantity;
            $item->write();
        }
        $this->changed($cart);
    }

    public function remove(int $itemID): void
    {
        $this->setQuantity($itemID, 0);
    }

    public function clear(): void
    {
        $cart = $this->current();
        if (!$cart) {
            return;
        }
        foreach ($cart->Items() as $item) {
            $item->delete();
        }
        $this->changed($cart);
    }

    /**
     * Refresh the cart against the live purchasables: lines whose purchasable
     * is gone or no longer purchasable are dropped, title and price follow the
     * purchasable, and the total is recomputed. Runs on every change and before
     * the cart is placed.
     */
    public function recalculate(Order $cart): void
    {
        if (!$cart->isCart()) {
            return;
        }
        $orderService = OrderService::singleton();
        foreach ($cart->Items() as $item) {
            $purchasable = $item->getLivePurchasable();
            if (!$purchasable || !$purchasable->hasMethod('CanPurchase') || !$purchasable->CanPurchase(Security::getCurrentUser())) {
                $item->delete();
                continue;
            }
            $orderService->snapshot($item, $purchasable);
            // E.g. the stock went down since the item was added.
            $limit = $this->maxQuantityFor($purchasable);
            if ((int) $item->Quantity > $limit) {
                $item->Quantity = $limit;
            }
            if ($item->isChanged()) {
                $item->write();
            }
        }

        $this->syncAdjustments($cart, $this->computeAdjustments($cart));

        $total = round($cart->getSubtotal() + $cart->getAdjustmentsTotal(), 2);
        $cart->extend('updateCartTotal', $total);
        $cart->TotalAmount = max(0, $total);
        $cart->write();
    }

    /**
     * Apply a discount code to the cart. Returns a notice for the customer if
     * the code is not better than the discount the cart already has, else null.
     *
     * @throws InvalidArgumentException for an unknown, expired or restricted code
     */
    /**
     * @param array $data the posted discount form (CartController::discount()), for extensions
     * @return string|null a notice, e.g. that a better discount already applies
     * @throws InvalidArgumentException for a code that is not valid
     */
    public function applyDiscountCode(Order $cart, string $code, array $data = []): ?string
    {
        $handled = false;
        $notice = null;
        $this->extend('updateApplyDiscountCode', $handled, $notice, $cart, $code, $data);
        if ($handled) {
            return $notice;
        }
        $code = trim($code);
        $discount = Discount::findByCode($code);
        $member = $cart->MemberID ? $cart->Member() : null;
        if (!$discount || !$discount->appliesTo($member)) {
            throw new InvalidArgumentException(_t(self::class . '.InvalidCode', 'Dieser Rabattcode ist nicht gültig.'));
        }
        $current = DiscountCalculator::bestDiscount($cart);
        $cart->DiscountCode = $discount->Code;
        $cart->write();
        $this->changed($cart);
        if ($current && (float) $current->Percent >= (float) $discount->Percent && $current->ID !== $discount->ID) {
            return _t(
                self::class . '.BetterDiscount',
                'Ihr bestehender Rabatt ist höher; der Rabattcode wird nicht zusätzlich angerechnet.'
            );
        }
        return null;
    }

    /**
     * The country the cart is shipped to (shipping regions, ShippingZone): one of
     * Address.allowed_countries. Recalculates the cart if it changed.
     *
     * @return bool whether the country changed
     * @throws InvalidArgumentException for a country that is not offered
     */
    public function setDeliveryCountry(Order $cart, string $country): bool
    {
        $country = strtoupper(trim($country));
        if (!array_key_exists($country, Address::countryOptions())) {
            throw new InvalidArgumentException(_t(self::class . '.ChooseCountry', 'Bitte wählen Sie ein Land.'));
        }
        if ($cart->DeliveryCountry === $country) {
            return false;
        }
        $cart->DeliveryCountry = $country;
        $cart->write();
        $this->recalculate($cart);
        return true;
    }

    public function removeDiscountCode(Order $cart): void
    {
        if ($cart->DiscountCode) {
            $cart->DiscountCode = null;
            $cart->write();
            $this->changed($cart);
        }
    }

    /** Whether any discount codes are active, to show the code field at all. */
    public function discountCodesAvailable(): bool
    {
        return Discount::get()->filter('Active', true)->exclude('Code', [null, ''])->exists();
    }

    /**
     * @return OrderAdjustment[] unsaved
     */
    private function computeAdjustments(Order $cart): array
    {
        $adjustments = [];
        if (!$cart->Items()->exists()) {
            return $adjustments;
        }
        foreach ((array) static::config()->get('adjustment_calculators') as $service) {
            if (!$service) {
                continue;
            }
            $calculator = Injector::inst()->get($service);
            if (!$calculator instanceof AdjustmentCalculator) {
                throw new \LogicException($service . ' does not implement ' . AdjustmentCalculator::class);
            }
            foreach ($calculator->calculate($cart, $adjustments) as $adjustment) {
                $adjustments[] = $adjustment;
            }
        }
        return $adjustments;
    }

    /**
     * Store the computed lines; untouched when nothing changed, so viewing the
     * cart does not rewrite them on every request.
     *
     * @param OrderAdjustment[] $adjustments
     */
    private function syncAdjustments(Order $cart, array $adjustments): void
    {
        $existing = $cart->Adjustments()->toArray();
        $old = array_map(fn (OrderAdjustment $a) => $a->signature(), $existing);
        $new = array_map(fn (OrderAdjustment $a) => $a->signature(), $adjustments);
        if ($old === $new) {
            return;
        }
        foreach ($existing as $adjustment) {
            $adjustment->delete();
        }
        foreach ($adjustments as $i => $adjustment) {
            $adjustment->OrderID = $cart->ID;
            $adjustment->Sort = $i + 1;
            $adjustment->write();
        }
    }

    /**
     * Forget the cart in this session, e.g. after it was placed.
     */
    public function forget(): void
    {
        $this->getSession()?->clear(static::config()->get('session_key'));
        $this->setCountCookie(0);
    }

    public function maxQuantity(): int
    {
        return max(1, (int) static::config()->get('max_quantity'));
    }

    /**
     * Most of this purchasable one cart may hold: max_quantity, lowered by
     * updateMaxQuantity(int &$max) on the purchasable (e.g. StockExtension).
     */
    public function maxQuantityFor(DataObject $purchasable): int
    {
        $max = $this->maxQuantity();
        $purchasable->extend('updateMaxQuantity', $max);
        return max(0, $max);
    }

    /** @throws InvalidArgumentException naming how many are left */
    private function assertAvailable(DataObject $purchasable, int $quantity): void
    {
        $limit = $this->maxQuantityFor($purchasable);
        if ($quantity > $limit && $limit < $this->maxQuantity()) {
            throw new InvalidArgumentException($limit > 0
                ? _t(self::class . '.OnlyLeft', 'Davon sind nur noch {count} Stück vorrätig.', ['count' => $limit])
                : _t(self::class . '.SoldOut', 'Dieser Titel ist vergriffen.'));
        }
    }

    private function canAdd(DataObject $purchasable, int $quantity, Order $cart): bool
    {
        $can = $purchasable->CanPurchase(Security::getCurrentUser());
        $purchasable->extend('updateCanAddToCart', $can, $quantity, $cart);
        return (bool) $can;
    }

    private function changed(Order $cart): void
    {
        $this->recalculate($cart);
        $cart->extend('onCartChanged');
        $this->setCountCookie($cart->getItemCount());
    }

    private function sessionCart(?Member $member): ?Order
    {
        $id = (int) $this->getSession()?->get(static::config()->get('session_key'));
        if (!$id) {
            return null;
        }
        $cart = Order::get()->filter(['ID' => $id, 'Status' => Order::STATUS_CART])->first();
        // A cart that belongs to a member is only valid for that member.
        if ($cart && $cart->MemberID && (!$member || (int) $cart->MemberID !== (int) $member->ID)) {
            return null;
        }
        return $cart;
    }

    private function memberCart(Member $member, ?Order $except): ?Order
    {
        $list = Order::get()
            ->filter(['MemberID' => $member->ID, 'Status' => Order::STATUS_CART])
            ->sort('LastEdited', 'DESC');
        if ($except) {
            $list = $list->exclude('ID', $except->ID);
        }
        return $list->first();
    }

    /** Move the lines of $from into $into (adding quantities) and delete $from. */
    private function merge(Order $from, Order $into): void
    {
        foreach ($from->Items() as $item) {
            $existing = $into->Items()->filter([
                'PurchasableClass' => $item->PurchasableClass,
                'PurchasableID' => $item->PurchasableID,
            ])->first();
            if ($existing) {
                $existing->Quantity = min((int) $existing->Quantity + (int) $item->Quantity, $this->maxQuantity());
                $existing->write();
                $item->delete();
            } else {
                $item->OrderID = $into->ID;
                $item->write();
            }
        }
        if (!$into->DiscountCode && $from->DiscountCode) {
            $into->DiscountCode = $from->DiscountCode;
        }
        $from->delete();
        $this->recalculate($into);
    }

    private function remember(Order $cart): void
    {
        $session = $this->getSession();
        if ($session && (int) $session->get(static::config()->get('session_key')) !== (int) $cart->ID) {
            $session->set(static::config()->get('session_key'), $cart->ID);
        }
    }

    private function setCountCookie(int $count): void
    {
        $name = (string) static::config()->get('cookie_name');
        if ($count <= 0) {
            Cookie::force_expiry($name);
            return;
        }
        // Readable by scripts on purpose: it only carries the item count.
        Cookie::set($name, (string) $count, 30, null, null, false, false);
    }
}
