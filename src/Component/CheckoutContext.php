<?php

namespace Atwx\Checkout\Component;

use Atwx\Checkout\Model\Order;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Security\Member;

/**
 * What the checkout components work with, handed in instead of read from
 * globals (current user, current controller), so components can be used and
 * tested outside a request.
 *
 * $member is the customer the order belongs to: the logged-in member, or the
 * account a component created while placing the order (AccountComponent).
 * $values lets components pass things between apply() and onPlaced().
 */
class CheckoutContext
{
    use Injectable;

    public array $values = [];

    public function __construct(
        public readonly ?Order $cart,
        public ?Member $member = null,
        public readonly ?HTTPRequest $request = null,
        public readonly string $checkoutLink = '',
    ) {
    }

    public function isGuest(): bool
    {
        return !$this->member || !$this->member->exists();
    }
}
