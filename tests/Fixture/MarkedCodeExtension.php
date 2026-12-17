<?php

namespace Atwx\Checkout\Tests\Fixture;

use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Service\CartService;
use SilverStripe\Core\Extension;
use SilverStripe\Dev\TestOnly;

/**
 * Takes over discount codes posted with Marked=1 (CartService::applyDiscountCode()
 * hook updateApplyDiscountCode).
 *
 * @extends Extension<CartService>
 */
class MarkedCodeExtension extends Extension implements TestOnly
{
    protected function updateApplyDiscountCode(bool &$handled, ?string &$notice, Order $cart, string $code, array $data): void
    {
        if (empty($data['Marked'])) {
            return;
        }
        $cart->DiscountCode = 'Marked: ' . trim($code);
        $cart->write();
        $handled = true;
        $notice = 'marked';
    }
}
