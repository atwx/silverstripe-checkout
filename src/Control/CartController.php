<?php

namespace Atwx\Checkout\Control;

use Atwx\Checkout\Model\ShippingZone;
use Atwx\Checkout\Extension\PurchasableExtension;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Service\CartService;
use Atwx\Checkout\Service\CheckoutLinks;
use InvalidArgumentException;
use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\ClassInfo;
use SilverStripe\Model\ArrayData;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\SecurityToken;
use SilverStripe\i18n\i18n;

/**
 * Cart page and endpoints. Every POST answers JSON for script requests (Accept:
 * application/json or X-Requested-With) and redirects back otherwise, so the
 * same forms work with and without JavaScript.
 *
 *   GET  /checkout/cart          the cart page (redirects to the CartPage if the CMS has one)
 *   GET  /checkout/cart/json     cart state + rendered drawer content
 *   POST /checkout/cart/add      PurchasableClass, PurchasableID, Quantity
 *   POST /checkout/cart/update   ItemID, Quantity (0 removes)
 *   POST /checkout/cart/remove   ItemID
 *
 * All POSTs require the SecurityID token.
 */
class CartController extends Controller
{
    use CartPageControllerTrait;

    public const MESSAGE_SESSION_KEY = 'Atwx\\Checkout.CartMessage';

    private static string $url_segment = 'checkout/cart';

    /** After a no-JS "add to cart", go to the cart page instead of back. */
    private static bool $redirect_after_add = false;

    private static array $allowed_actions = [
        'json',
        'add',
        'update',
        'remove',
        'discount',
        'removediscount',
        'country',
    ];

    /**
     * Standalone cart page for projects without a CartPage (e.g. without the
     * CMS). Override Atwx/Checkout/Control/CartController.ss in your theme to
     * put it into your layout.
     */
    public function index(HTTPRequest $request): HTTPResponse
    {
        $page = CheckoutLinks::singleton()->cartPage();
        if ($page) {
            return $this->redirect($page->Link());
        }
        $html = $this->customise([
            'Title' => _t(self::class . '.Title', 'Warenkorb'),
            'Lang' => str_replace('_', '-', i18n::get_locale()),
        ])->renderWith(['Atwx/Checkout/Control/CartController']);
        return HTTPResponse::create($html)->addHeader('Cache-Control', 'no-store');
    }

    public function json(HTTPRequest $request): HTTPResponse
    {
        return $this->jsonResponse();
    }

    public function add(HTTPRequest $request): HTTPResponse
    {
        if ($error = $this->guard($request)) {
            return $error;
        }
        $purchasable = $this->findPurchasable(
            (string) $request->postVar('PurchasableClass'),
            (int) $request->postVar('PurchasableID')
        );
        if (!$purchasable) {
            return $this->respond($request, 404, _t(self::class . '.NotFound', 'Artikel nicht gefunden.'));
        }
        try {
            CartService::singleton()->add($purchasable, max(1, (int) ($request->postVar('Quantity') ?: 1)));
        } catch (InvalidArgumentException $e) {
            return $this->respond($request, 400, $e->getMessage());
        }
        return $this->respond($request, 200, null, true);
    }

    public function update(HTTPRequest $request): HTTPResponse
    {
        if ($error = $this->guard($request)) {
            return $error;
        }
        try {
            CartService::singleton()->setQuantity(
                (int) $request->postVar('ItemID'),
                (int) $request->postVar('Quantity')
            );
        } catch (InvalidArgumentException $e) {
            return $this->respond($request, 400, $e->getMessage());
        }
        return $this->respond($request, 200);
    }

    public function remove(HTTPRequest $request): HTTPResponse
    {
        if ($error = $this->guard($request)) {
            return $error;
        }
        CartService::singleton()->remove((int) $request->postVar('ItemID'));
        return $this->respond($request, 200);
    }

    /** POST Code: apply a discount code to the cart. */
    public function discount(HTTPRequest $request): HTTPResponse
    {
        if ($error = $this->guard($request)) {
            return $error;
        }
        $cart = CartService::singleton()->current();
        if (!$cart) {
            return $this->respond($request, 400, _t(self::class . '.NoCart', 'Ihr Warenkorb ist leer.'));
        }
        try {
            $notice = CartService::singleton()->applyDiscountCode(
                $cart,
                (string) $request->postVar('Code'),
                (array) $request->postVars()
            );
        } catch (InvalidArgumentException $e) {
            return $this->respond($request, 400, $e->getMessage());
        }
        return $this->respond($request, 200, $notice);
    }

    public function removediscount(HTTPRequest $request): HTTPResponse
    {
        if ($error = $this->guard($request)) {
            return $error;
        }
        if ($cart = CartService::singleton()->current()) {
            CartService::singleton()->removeDiscountCode($cart);
        }
        return $this->respond($request, 200);
    }

    public function Link($action = null): string
    {
        return Controller::join_links('/', static::config()->get('url_segment'), $action);
    }

    /**
     * Cart state for scripts. 'html' is the rendered drawer content
     * (Atwx/Checkout/Includes/CartContents), so themes only override templates.
     *
     * @return array<string, mixed>
     */
    public function cartData(?Order $cart, ?string $message = null): array
    {
        $items = [];
        if ($cart) {
            foreach ($cart->Items() as $item) {
                $items[] = [
                    'id' => $item->ID,
                    'title' => $item->TitleSnapshot,
                    'quantity' => (int) $item->Quantity,
                    'price' => (float) $item->PriceSnapshot,
                    'subtotal' => $item->getSubtotal(),
                    'link' => $item->PurchasableLink(),
                ];
            }
        }
        return [
            'count' => $cart ? $cart->getItemCount() : 0,
            'total' => $cart ? (float) $cart->TotalAmount : 0.0,
            'totalFormatted' => $cart?->TotalFormatted(),
            'items' => $items,
            'message' => $message,
            'adjustments' => $cart ? array_map(fn ($a) => [
                'type' => $a->Type,
                'title' => $a->Title,
                'amount' => (float) $a->Amount,
            ], $cart->Adjustments()->toArray()) : [],
            'html' => (string) ArrayData::create([
                'Cart' => $cart,
            ])->renderWith('Atwx/Checkout/Includes/CartContents'),
        ];
    }

    /**
     * POST /checkout/cart/country (Country, SecurityID): the country the cart is
     * shipped to, with shipping regions (ShippingZone.enabled). Posted by the
     * country fields at the checkout (client/dist/delivery-country.js), which
     * replace the totals with 'totalsHtml' and the form's CartTotal with 'total';
     * 'deliverable' tells whether the shop ships there.
     */
    public function country(HTTPRequest $request): HTTPResponse
    {
        if (!ShippingZone::isEnabled()) {
            return $this->httpError(404);
        }
        if ($response = $this->guard($request)) {
            return $response;
        }
        $cart = CartService::singleton()->current();
        if (!$cart) {
            return $this->respondCountry($request, 400, _t(self::class . '.EmptyCart', 'Ihr Warenkorb ist leer.'));
        }
        try {
            CartService::singleton()->setDeliveryCountry($cart, (string) $request->postVar('Country'));
        } catch (InvalidArgumentException $e) {
            return $this->respondCountry($request, 400, $e->getMessage());
        }
        return $this->respondCountry($request, 200);
    }

    private function respondCountry(HTTPRequest $request, int $status, ?string $message = null): HTTPResponse
    {
        if (!$this->wantsJson($request)) {
            return $this->respond($request, $status, $message);
        }
        $cart = CartService::singleton()->current();
        $data = $this->cartData($cart, $message);
        $data['deliverable'] = !$cart || $cart->IsDeliverable();
        $data['totalsHtml'] = $cart
            ? (string) ArrayData::create(['Order' => $cart])->renderWith('Atwx/Checkout/Includes/OrderTotals')
            : '';
        return $this->jsonResponse($data, $status);
    }

    private function guard(HTTPRequest $request): ?HTTPResponse
    {
        if (!$request->isPOST()) {
            return HTTPResponse::create('Method not allowed', 405)->addHeader('Allow', 'POST');
        }
        if (!SecurityToken::inst()->checkRequest($request)) {
            return $this->respond(
                $request,
                400,
                _t(self::class . '.InvalidToken', 'Die Sitzung ist abgelaufen. Bitte laden Sie die Seite neu.')
            );
        }
        return null;
    }

    /**
     * Only DataObjects carrying PurchasableExtension may be addressed, so the
     * class name from the request cannot reach arbitrary records.
     */
    private function findPurchasable(string $class, int $id): ?DataObject
    {
        if (!$id || !$class || !ClassInfo::exists($class) || !is_subclass_of($class, DataObject::class)) {
            return null;
        }
        $class = ClassInfo::class_name($class);
        if (!DataObject::singleton($class)->hasExtension(PurchasableExtension::class)) {
            return null;
        }
        $record = DataObject::get_by_id($class, $id);
        return $record && $record->canView() ? $record : null;
    }

    private function respond(HTTPRequest $request, int $status, ?string $message = null, bool $added = false): HTTPResponse
    {
        if ($this->wantsJson($request)) {
            $data = $this->cartData(CartService::singleton()->current(), $message);
            $data['added'] = $added;
            return $this->jsonResponse($data, $status);
        }
        if ($message) {
            $request->getSession()->set(self::MESSAGE_SESSION_KEY, $message);
        }
        $cartLink = CheckoutLinks::singleton()->cartLink();
        $back = $request->postVar('BackURL') ?: $request->getHeader('Referer');
        if ($added && static::config()->get('redirect_after_add')) {
            $back = $cartLink;
        }
        return $this->redirect($back && Director::is_site_url($back) ? $back : $cartLink);
    }

    private function jsonResponse(?array $data = null, int $status = 200): HTTPResponse
    {
        $data ??= $this->cartData(CartService::singleton()->current());
        return HTTPResponse::create(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $status)
            ->addHeader('Content-Type', 'application/json; charset=utf-8')
            ->addHeader('Cache-Control', 'no-store');
    }

    private function wantsJson(HTTPRequest $request): bool
    {
        return $request->isAjax() || str_contains((string) $request->getHeader('Accept'), 'application/json');
    }
}
