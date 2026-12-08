<?php

namespace Atwx\Checkout\Control;

use Atwx\Checkout\Service\CheckoutLinks;
use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\i18n\i18n;

/**
 * The withdrawal function without the CMS, at /checkout/withdraw (see
 * WithdrawalPageControllerTrait). With a WithdrawalFormPage it redirects there.
 * Template: Atwx/Checkout/Control/WithdrawalController.ss ($Mode).
 */
class WithdrawalController extends Controller
{
    use WithdrawalPageControllerTrait {
        index as traitIndex;
    }

    private static string $url_segment = 'checkout/withdraw';

    private static array $allowed_actions = [
        'index',
        'received',
        'WithdrawalForm',
    ];

    public function index(HTTPRequest $request)
    {
        $page = CheckoutLinks::singleton()->withdrawalFormPage();
        if ($page) {
            $order = $request->getVar('order');
            return $this->redirect($page->Link() . ($order ? '?order=' . urlencode($order) : ''));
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

    protected function withdrawalView(string $action, string $mode, array $data)
    {
        $data['Mode'] = $mode;
        $html = $this->customise($data)->renderWith($this->getViewer($action));
        return HTTPResponse::create($html)->addHeader('Cache-Control', 'no-store');
    }
}
