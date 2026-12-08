<?php

namespace Atwx\Checkout\Page;

use Atwx\Checkout\Control\WithdrawalPageControllerTrait;
use PageController;

// Optional CMS integration, see CartPageController.php.
if (!class_exists(\SilverStripe\CMS\Controllers\ContentController::class) || !class_exists(\PageController::class)) {
    return;
}

/**
 * @property WithdrawalFormPage $dataRecord
 * @method WithdrawalFormPage data()
 */
class WithdrawalFormPageController extends PageController
{
    use WithdrawalPageControllerTrait;

    private static array $allowed_actions = [
        'received',
        'WithdrawalForm',
    ];

    protected function withdrawalTitle(): string
    {
        return (string) $this->data()->Title;
    }
}
