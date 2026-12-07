<?php

namespace Atwx\Checkout\Control;

use Atwx\Checkout\Service\CheckoutLinks;
use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\i18n\i18n;

/**
 * The customer account without the CMS, at /checkout/account (see
 * AccountPageControllerTrait). With an AccountPage it redirects there.
 * Template: Atwx/Checkout/Control/AccountController.ss ($Mode).
 */
class AccountController extends Controller
{
    use AccountPageControllerTrait {
        index as traitIndex;
    }

    private static string $url_segment = 'checkout/account';

    private static array $allowed_actions = [
        'index',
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

    public function index(HTTPRequest $request)
    {
        $page = CheckoutLinks::singleton()->accountPage();
        if ($page) {
            $back = $request->getVar('BackURL');
            return $this->redirect($page->Link() . ($back ? '?BackURL=' . urlencode($back) : ''));
        }
        return $this->traitIndex($request);
    }

    public function Link($action = null): string
    {
        return Controller::join_links('/', static::config()->get('url_segment'), $action);
    }

    public function Lang(): string
    {
        return str_replace('_', '-', i18n::get_locale());
    }

    protected function accountView(string $action, string $mode, array $data)
    {
        $data['Mode'] = $mode;
        $html = $this->customise($data)->renderWith($this->getViewer($action));
        return HTTPResponse::create($html)->addHeader('Cache-Control', 'no-store');
    }
}
