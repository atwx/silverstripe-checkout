<?php

namespace Atwx\Checkout\Page;

use Atwx\Checkout\Control\AccountPageControllerTrait;
use PageController;
use SilverStripe\Control\HTTPResponse;

// Optional CMS integration, see CartPageController.php.
if (!class_exists(\SilverStripe\CMS\Controllers\ContentController::class) || !class_exists(\PageController::class)) {
    return;
}

/**
 * @property AccountPage $dataRecord
 * @method AccountPage data()
 */
class AccountPageController extends PageController
{
    use AccountPageControllerTrait;

    private static array $allowed_actions = [
        'register',
        'orders',
        'order',
        'addresses',
        'profile',
        'logout',
        'LoginForm',
        'RegisterForm',
        'AddressForm',
        'ProfileForm',
    ];

    protected function accountView(string $action, string $mode, array $data)
    {
        $data['Mode'] = $mode;
        $this->getResponse()->addHeader('Cache-Control', 'no-store');
        return $this->customise($data)->renderWith($this->getViewer($action));
    }
}
