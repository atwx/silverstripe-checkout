<?php

namespace Atwx\Checkout\Page;

use Atwx\Checkout\Control\CheckoutPageControllerTrait;
use PageController;

// Optional CMS integration, see CartPageController.php.
if (!class_exists(\SilverStripe\CMS\Controllers\ContentController::class) || !class_exists(\PageController::class)) {
    return;
}

/**
 * @property CheckoutPage $dataRecord
 * @method CheckoutPage data()
 */
class CheckoutPageController extends PageController
{
    use CheckoutPageControllerTrait;

    private static array $allowed_actions = [
        'CheckoutForm',
        'thanks',
        'cancelled',
        'retry',
    ];

    private static array $url_handlers = [
        'thanks/$Token!' => 'thanks',
        'cancelled/$Token!' => 'cancelled',
        'retry/$Token!' => 'retry',
    ];
}
