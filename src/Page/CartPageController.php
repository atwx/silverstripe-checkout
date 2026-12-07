<?php

namespace Atwx\Checkout\Page;

use Atwx\Checkout\Control\CartPageControllerTrait;
use PageController;

// Optional CMS integration: without silverstripe/cms (and the project's PageController
// class) this class is not declared at all, so the config system, which loads
// every class in the manifest, does not fail on the missing parent.
if (!class_exists(\SilverStripe\CMS\Controllers\ContentController::class) || !class_exists(\PageController::class)) {
    return;
}

/**
 * @property CartPage $dataRecord
 * @method CartPage data()
 */
class CartPageController extends PageController
{
    use CartPageControllerTrait;
}
