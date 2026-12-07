<?php

namespace Atwx\Checkout\Control;

use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Payment\GatewayRegistry;
use Atwx\Checkout\Payment\PaymentStatus;
use Atwx\Checkout\Service\CheckoutLinks;
use Atwx\Checkout\Service\PaymentService;
use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\i18n\i18n;

/**
 * The checkout without the CMS, and the return from payment providers.
 * Customer-facing order URLs use the order's AccessToken (never the
 * sequential ID, so orders cannot be enumerated):
 *
 *   GET  /checkout                  checkout form (redirects to the CheckoutPage if the CMS has one)
 *   GET  /checkout/return/$Token    return from the gateway; reconciles + routes
 *   GET  /checkout/thanks/$Token    thanks page (also while a payment is being confirmed)
 *   GET  /checkout/cancelled/$Token payment not completed, with retry
 *   POST /checkout/retry/$Token     start a new payment for the order
 *
 * The pages render Atwx/Checkout/Control/CheckoutController.ss ($Mode is the
 * action); override it in your theme to use your layout.
 */
class CheckoutController extends Controller
{
    use CheckoutPageControllerTrait;

    private static string $url_segment = 'checkout';

    private static array $allowed_actions = [
        'index',
        'CheckoutForm',
        'handleReturn',
        'thanks',
        'cancelled',
        'retry',
    ];

    private static array $url_handlers = [
        'return/$Token!' => 'handleReturn',
        'thanks/$Token!' => 'thanks',
        'cancelled/$Token!' => 'cancelled',
        'retry/$Token!' => 'retry',
    ];

    public function index(HTTPRequest $request)
    {
        $page = CheckoutLinks::singleton()->checkoutPage();
        if ($page) {
            return $this->redirect($page->Link());
        }
        return $this->checkoutView('index', ['Title' => _t(self::class . '.Title', 'Kasse')]);
    }

    /**
     * The customer has returned from the gateway. Reconcile the order's most
     * recent payment, then route to the thanks or cancelled page. The webhook is
     * the authoritative signal — this is purely for UX.
     *
     * A payment that is still pending (e.g. bank transfer, slow provider)
     * is routed to the success target, which is expected to show a "being
     * confirmed" state; open (abandoned), failed and cancelled payments go to
     * the cancel target.
     */
    public function handleReturn(HTTPRequest $request): HTTPResponse
    {
        $order = $this->checkoutOrder($request);
        if (!$order) {
            return $this->httpError(404);
        }

        $payment = $order->Payments()->sort('Created DESC')->first();
        if ($payment && $payment->GatewayCode) {
            $gateway = GatewayRegistry::get($payment->GatewayCode);
            PaymentService::singleton()->reconcile($payment, $gateway);
            $order = Order::get()->byID($order->ID) ?: $order;
            $payment = $order->Payments()->sort('Created DESC')->first();
        }

        $status = $payment ? PaymentStatus::tryFrom((string) $payment->Status) : null;
        // Pending (being processed) is shown as "being confirmed" on the success
        // target; open (not paid, can be resumed) goes to the cancel target.
        if ($order->isCompleted() || ($status && !$status->isFinal() && !$status->isOpen())) {
            return $this->redirect($order->SuccessUrl ?: $this->Link('thanks/' . $order->AccessToken));
        }
        return $this->redirect($order->CancelUrl ?: $this->Link('cancelled/' . $order->AccessToken));
    }

    public function Link($action = null): string
    {
        return Controller::join_links('/', static::config()->get('url_segment'), $action);
    }

    /** For the html lang attribute of the standalone templates. */
    public function Lang(): string
    {
        return str_replace('_', '-', i18n::get_locale());
    }

    protected function checkoutView(string $action, array $data)
    {
        $data['Mode'] = $action;
        $html = $this->customise($data)->renderWith($this->getViewer($action));
        return HTTPResponse::create($html)->addHeader('Cache-Control', 'no-store');
    }
}
