<?php

namespace Atwx\Checkout\Tests\Fixture;

use Atwx\Checkout\Extension\PurchasableExtension;
use SilverStripe\Dev\TestOnly;
use SilverStripe\ORM\DataObject;

/**
 * A minimal app-style purchasable used by the test suite. The PurchasableExtension
 * is applied via each test's $required_extensions, so only Title lives here.
 *
 * @mixin PurchasableExtension
 */
class TestPurchasable extends DataObject implements TestOnly
{
    private static string $table_name = 'Atwx_Checkout_TestPurchasable';

    private static array $db = [
        'Title' => 'Varchar(255)',
        // Grams; read by PurchasableExtension::getPurchasableWeight() (default field name).
        'Weight' => 'Int',
    ];

    /** Visible to guests, like a product in a shop (the cart only adds what may be viewed). */
    public function canView($member = null): bool
    {
        return true;
    }
}
