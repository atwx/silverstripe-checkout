<?php

namespace Atwx\Checkout\Service;

use Atwx\Checkout\Extension\PurchasableExtension;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\OrderItem;
use InvalidArgumentException;
use SilverStripe\Control\Controller;
use SilverStripe\Control\Cookie;
use SilverStripe\Control\Session;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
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
 * Hooks (on the cart Order): onCartCreated, onCartChanged, updateCartTotal(&$total)
 * Hooks (on the purchasable): updateCanAddToCart(&$can, $quantity, $cart)
 */
class CartService
{
    use Injectable;
    use Configurable;

    private static string $session_key = 'Atwx\Checkout.CartID';

    private static string $cookie_name = 'checkout_cart';

    /** Upper bound per line; apps can lower it per purchasable via updateCanAddToCart. */
    private static int $max_quantity = 99;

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
            if ($item->isChanged()) {
                $item->write();
            }
        }

        $total = $cart->getSubtotal();
        $cart->extend('updateCartTotal', $total);
        $cart->TotalAmount = $total;
        $cart->write();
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
