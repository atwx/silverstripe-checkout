<?php

namespace Atwx\Checkout\Control;

use Atwx\Checkout\Component\BillingAddressComponent;
use Atwx\Checkout\Component\CheckoutComponent;
use Atwx\Checkout\Component\CheckoutComponents;
use Atwx\Checkout\Component\CheckoutContext;
use Atwx\Checkout\Component\ShippingAddressComponent;
use Atwx\Checkout\Forms\CheckoutValidator;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\ShippingZone;
use Atwx\Checkout\Service\CartService;
use Atwx\Checkout\Service\CheckoutLinks;
use Atwx\Checkout\Service\CheckoutService;
use InvalidArgumentException;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\FormAction;
use SilverStripe\Forms\HiddenField;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\Security\Security;
use SilverStripe\Security\SecurityToken;
use SilverStripe\View\Requirements;

/**
 * One-page checkout for any controller: contact and addresses, payment method,
 * order summary, terms, and the "zahlungspflichtig bestellen" button, plus
 * the thanks and cancelled pages (<link>/thanks/<token>, <link>/cancelled/<token>).
 *
 * Used by the module's CheckoutController (/checkout, without the CMS) and the
 * CheckoutPage page type. A controller using it must allow the actions
 * CheckoutForm, thanks, cancelled and retry, and its templates include
 * Atwx/Checkout/Includes/CheckoutPageContent (and ...ThanksContent,
 * ...CancelledContent for the other two actions).
 *
 * The form is built from the checkout components (CheckoutComponents.components:
 * contact, billing, shipping, account, payment, note, terms, privacy), which
 * also validate the submission and store it on the order; change the checkout
 * there, see CheckoutComponent.
 *
 * Hooks on the controller: updateCheckoutComponents(&$components, $context),
 * updateCheckoutRequiredFields(&$fields), updateCheckoutForm($form, $context)
 */
trait CheckoutPageControllerTrait
{
    use CartPageControllerTrait;

    public function CheckoutForm(): ?Form
    {
        $cart = $this->Cart();
        if (!$cart || !$cart->Items()->exists()) {
            return null;
        }
        $context = $this->checkoutContext($cart);
        $components = $this->checkoutComponents($context);

        $fields = FieldList::create();
        foreach ($components as $component) {
            $group = $component->formFields($context);
            if ($group) {
                $fields->push($group);
            }
        }
        // The total the customer saw; the order is refused if it changed meanwhile.
        $fields->push(HiddenField::create('CartTotal', '', number_format((float) $cart->TotalAmount, 2, '.', '')));

        $actions = FieldList::create(
            FormAction::create('doPlaceOrder', _t(__TRAIT__ . '.PlaceOrder', 'Zahlungspflichtig bestellen'))
                ->addExtraClass('checkout-button checkout-button--order')
        );

        $required = [];
        $this->extend('updateCheckoutRequiredFields', $required);

        $form = Form::create($this, 'CheckoutForm', $fields, $actions, CheckoutValidator::forComponents($components, $context, $required));
        $form->addExtraClass('checkout-form');
        $this->filterCheckoutSessionData($form, $components);
        if (ShippingZone::isEnabled()) {
            $this->prepareDeliveryCountry($form, $context);
        }
        $this->extend('updateCheckoutForm', $form, $context);
        return $form;
    }

    /**
     * With shipping regions: the country fields post the chosen country right away
     * (CartController::country(), client/dist/delivery-country.js), so the totals
     * beside the form follow it; CheckoutService::applyDeliveryCountry() checks it
     * when the order is placed.
     */
    protected function prepareDeliveryCountry(Form $form, CheckoutContext $context): void
    {
        $cart = $context->cart;
        if (!$cart) {
            return;
        }
        // After a refused order the form is refilled from the session, with the total
        // shown then; the page shows the current one, which the order is checked against.
        $form->Fields()->dataFieldByName('CartTotal')
            ?->setValue(number_format((float) $cart->TotalAmount, 2, '.', ''));

        // Address fields without a stored address start with the country of the cart.
        $member = $context->member;
        foreach ([BillingAddressComponent::PREFIX => 'BillingAddress', ShippingAddressComponent::PREFIX => 'ShippingAddress'] as $prefix => $relation) {
            $field = $form->Fields()->dataFieldByName($prefix . 'Country');
            $hasAddress = $member && $member->hasMethod($relation) && $member->$relation()->exists();
            if ($field && !$form->getSessionData() && !$hasAddress) {
                $field->setValue($cart->getDeliveryCountryCode());
            }
        }

        $form->setAttribute('data-checkout-delivery-country', CartController::singleton()->Link('country'));
        $form->setAttribute('data-checkout-not-deliverable', _t(
            __TRAIT__ . '.NotDeliverable',
            'Lieferungen in das gewählte Land sind über den Shop leider nicht möglich. Bitte wenden Sie sich an uns.'
        ));
        Requirements::javascript('atwx/silverstripe-checkout: client/dist/delivery-country.js', ['defer' => true]);
    }

    public function doPlaceOrder(array $data, Form $form): HTTPResponse
    {
        $cart = CartService::singleton()->current();
        if (!$cart || !$cart->Items()->exists()) {
            return $this->redirect(CheckoutLinks::singleton()->cartLink());
        }
        CartService::singleton()->recalculate($cart);

        if (abs((float) ($data['CartTotal'] ?? 0) - (float) $cart->TotalAmount) > 0.004) {
            $result = ValidationResult::create();
            $result->addError(_t(
                __TRAIT__ . '.CartChanged',
                'Ihr Warenkorb hat sich geändert. Bitte prüfen Sie die Bestellung und senden Sie sie erneut ab.'
            ));
            throw new ValidationException($result);
        }

        $context = $this->checkoutContext($cart);
        try {
            $url = CheckoutService::singleton()->placeOrder(
                $cart,
                $data,
                (string) ($data['PaymentMethod'] ?? ''),
                $this->Link(),
                $context
            );
        } catch (ValidationException $e) {
            // Refused by a component while placing (e.g. the account could not be created).
            $form->setSessionValidationResult($e->getResult());
            $form->setSessionData($form->getData());
            $this->filterCheckoutSessionData($form, $this->checkoutComponents($context));
            return $this->redirectBack();
        } catch (InvalidArgumentException $e) {
            $form->sessionMessage($e->getMessage(), ValidationResult::TYPE_ERROR);
            return $this->redirectBack();
        }
        $form->clearFormState();
        return $this->redirect($url);
    }

    /** Thanks page after the order (also shown while a payment is being confirmed). */
    public function thanks(HTTPRequest $request)
    {
        $order = $this->checkoutOrder($request);
        if (!$order) {
            return $this->httpError(404);
        }
        return $this->checkoutView('thanks', [
            'Order' => $order,
            'Title' => _t(__TRAIT__ . '.ThanksTitle', 'Vielen Dank für Ihre Bestellung'),
        ]);
    }

    /** Payment not completed: the order exists, the customer can try again. */
    public function cancelled(HTTPRequest $request)
    {
        $order = $this->checkoutOrder($request);
        if (!$order) {
            return $this->httpError(404);
        }
        if ($order->isCompleted()) {
            return $this->redirect($this->Link('thanks/' . $order->AccessToken));
        }
        return $this->checkoutView('cancelled', [
            'Order' => $order,
            'Title' => _t(__TRAIT__ . '.CancelledTitle', 'Zahlung nicht abgeschlossen'),
            'PaymentMethods' => $this->paymentMethodList(),
            'RetryLink' => $this->Link('retry/' . $order->AccessToken),
        ]);
    }

    /** POST from the cancelled page: start a new payment for the same order. */
    public function retry(HTTPRequest $request): HTTPResponse
    {
        $order = $this->checkoutOrder($request);
        if (!$order || !$request->isPOST() || !SecurityToken::inst()->checkRequest($request)) {
            return $this->httpError(400);
        }
        try {
            $url = CheckoutService::singleton()->pay($order, (string) $request->postVar('PaymentMethod'));
        } catch (InvalidArgumentException $e) {
            return $this->httpError(400);
        }
        return $this->redirect($url);
    }

    public function TermsLink(): ?string
    {
        return CheckoutLinks::singleton()->termsLink();
    }

    public function WithdrawalLink(): ?string
    {
        return CheckoutLinks::singleton()->withdrawalLink();
    }

    /**
     * Render an action with the controller's own template chain, so a page type
     * gets its layout (CheckoutPage_thanks) and the standalone controller its
     * full-page template (CheckoutController_thanks).
     */
    protected function checkoutView(string $action, array $data)
    {
        return $this->customise($data)->renderWith($this->getViewer($action));
    }

    protected function checkoutOrder(HTTPRequest $request): ?Order
    {
        $token = (string) ($request->param('Token') ?: $request->param('ID'));
        if (!preg_match('/^[a-f0-9]{32,64}$/', $token)) {
            return null;
        }
        return Order::get()->filter('AccessToken', $token)->exclude('Status', Order::STATUS_CART)->first();
    }

    /** Login link for guests at the checkout, returning here. */
    public function CheckoutLoginLink(): ?string
    {
        if (Security::getCurrentUser()) {
            return null;
        }
        $account = CheckoutLinks::singleton()->accountLink();
        return $account ? $account . '?BackURL=' . urlencode($this->Link()) : null;
    }

    /** What the checkout components work with: cart, customer, request, this checkout's link. */
    protected function checkoutContext(?Order $cart): CheckoutContext
    {
        return CheckoutContext::create($cart, Security::getCurrentUser(), $this->getRequest(), $this->Link());
    }

    /**
     * The components of this checkout (CheckoutComponents.components); hook
     * updateCheckoutComponents(&$components, $context) to change them for
     * one controller only.
     *
     * @return CheckoutComponent[]
     */
    protected function checkoutComponents(CheckoutContext $context): array
    {
        $components = CheckoutComponents::singleton()->active($context);
        $this->extend('updateCheckoutComponents', $components, $context);
        return $components;
    }

    /**
     * A failed submission keeps the entries in the session to refill the form;
     * components drop what must not be kept there (the password).
     */
    protected function filterCheckoutSessionData(Form $form, array $components): void
    {
        $data = $form->getSessionData();
        if (!is_array($data)) {
            return;
        }
        foreach ($components as $component) {
            $data = $component->filterSessionData($data);
        }
        $form->setSessionData($data);
    }

    protected function paymentMethodList(): ArrayList
    {
        $list = ArrayList::create();
        foreach (CheckoutService::singleton()->paymentMethods() as $code => $label) {
            $list->push(ArrayData::create(['Code' => $code, 'Label' => $label]));
        }
        return $list;
    }
}
