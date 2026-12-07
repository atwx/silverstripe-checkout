<?php

namespace Atwx\Checkout\Control;

use Atwx\Checkout\Forms\AddressFields;
use Atwx\Checkout\Forms\CheckoutValidator;
use Atwx\Checkout\Model\Address;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Service\CartService;
use Atwx\Checkout\Service\CheckoutLinks;
use Atwx\Checkout\Service\CheckoutService;
use Atwx\Checkout\Service\CustomerService;
use InvalidArgumentException;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\CompositeField;
use SilverStripe\Forms\ConfirmedPasswordField;
use SilverStripe\Forms\EmailField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\FormAction;
use SilverStripe\Forms\HeaderField;
use SilverStripe\Forms\HiddenField;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\OptionsetField;
use SilverStripe\Forms\TextareaField;
use SilverStripe\Forms\TextField;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\Security\Security;
use SilverStripe\Security\SecurityToken;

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
 * Guests can create a customer account with the order (CreateAccount and
 * Password; CheckoutService.account_creation), and the privacy policy is
 * confirmed with its own checkbox (CheckoutService.privacy_confirmation).
 *
 * Hooks on the controller: updateCheckoutForm($form), updateCheckoutRequiredFields(&$fields)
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
        $member = Security::getCurrentUser();
        $methods = CheckoutService::singleton()->paymentMethods();

        $fields = FieldList::create(array_merge(
            [
                HeaderField::create('ContactHeader', _t(__TRAIT__ . '.Contact', 'Kontakt'), 2),
                EmailField::create('Email', _t(__TRAIT__ . '.Email', 'E-Mail'), $member?->Email),
                TextField::create('Phone', _t(__TRAIT__ . '.Phone', 'Telefon (optional)')),
                HeaderField::create('BillingHeader', _t(__TRAIT__ . '.BillingAddress', 'Rechnungsadresse'), 2),
            ],
            AddressFields::create('Billing', $this->billingDefaults($member)),
            [
                CheckboxField::create(
                    'SeparateShipping',
                    _t(__TRAIT__ . '.SeparateShipping', 'An eine andere Adresse liefern'),
                    $member && $member->hasMethod('ShippingAddress') && $member->ShippingAddress()->exists()
                ),
                CompositeField::create(array_merge(
                    [HeaderField::create('ShippingHeader', _t(__TRAIT__ . '.ShippingAddress', 'Lieferadresse'), 2)],
                    AddressFields::create('Shipping', $member?->hasMethod('ShippingAddress') ? $member->ShippingAddress() : null)
                ))->setName('ShippingFields')->addExtraClass('checkout-shipping'),
            ]
        ));

        if ($this->accountCreationOffered()) {
            $fields->push(CheckboxField::create(
                'CreateAccount',
                _t(__TRAIT__ . '.CreateAccount', 'Kundenkonto anlegen (für schnellere Bestellungen und eine Übersicht Ihrer Bestellungen)')
            ));
            $fields->push(CompositeField::create(
                ConfirmedPasswordField::create('Password', _t(__TRAIT__ . '.Password', 'Passwort'))->setCanBeEmpty(true)
            )->setName('AccountFields')->addExtraClass('checkout-account-fields'));
        }

        $fields->push(HeaderField::create('PaymentHeader', _t(__TRAIT__ . '.PaymentMethod', 'Zahlungsart'), 2));
        if (count($methods) > 1) {
            $fields->push(OptionsetField::create('PaymentMethod', '', $methods, array_key_first($methods)));
        } else {
            $fields->push(LiteralField::create('PaymentMethodLabel', '<p class="checkout-payment-method">'
                . htmlspecialchars((string) reset($methods), ENT_QUOTES) . '</p>'));
            $fields->push(HiddenField::create('PaymentMethod', '', array_key_first($methods)));
        }

        $fields->push(TextareaField::create('Note', _t(__TRAIT__ . '.Note', 'Anmerkungen zur Bestellung (optional)'))->setRows(3));
        $fields->push(CheckboxField::create('AcceptTerms', $this->termsLabel())->setCustomValidationMessage(
            _t(__TRAIT__ . '.AcceptTermsRequired', 'Bitte bestätigen Sie die AGB und die Widerrufsbelehrung.')
        ));
        $required = array_merge(['Email', 'PaymentMethod', 'AcceptTerms'], AddressFields::required('Billing'));
        if (CheckoutService::config()->get('privacy_confirmation')) {
            $fields->push(CheckboxField::create('AcceptPrivacy', $this->privacyLabel())->setCustomValidationMessage(
                _t(__TRAIT__ . '.AcceptPrivacyRequired', 'Bitte bestätigen Sie, dass Sie die Datenschutzerklärung gelesen haben.')
            ));
            $required[] = 'AcceptPrivacy';
        }
        // The total the customer saw; the order is refused if it changed meanwhile.
        $fields->push(HiddenField::create('CartTotal', '', number_format((float) $cart->TotalAmount, 2, '.', '')));

        $actions = FieldList::create(
            FormAction::create('doPlaceOrder', _t(__TRAIT__ . '.PlaceOrder', 'Zahlungspflichtig bestellen'))
                ->addExtraClass('checkout-button checkout-button--order')
        );

        $this->extend('updateCheckoutRequiredFields', $required);

        $form = Form::create($this, 'CheckoutForm', $fields, $actions, CheckoutValidator::create($required));
        $form->addExtraClass('checkout-form');
        $this->forgetPassword($form);
        $this->extend('updateCheckoutForm', $form);
        return $form;
    }

    public function doPlaceOrder(array $data, Form $form): HTTPResponse
    {
        $cart = CartService::singleton()->current();
        if (!$cart || !$cart->Items()->exists()) {
            return $this->redirect(CheckoutLinks::singleton()->cartLink());
        }
        CartService::singleton()->recalculate($cart);

        $result = ValidationResult::create();
        if (abs((float) ($data['CartTotal'] ?? 0) - (float) $cart->TotalAmount) > 0.004) {
            $result->addError(_t(
                __TRAIT__ . '.CartChanged',
                'Ihr Warenkorb hat sich geändert. Bitte prüfen Sie die Bestellung und senden Sie sie erneut ab.'
            ));
        }
        if (!$result->isValid()) {
            throw new ValidationException($result);
        }

        if (!empty($data['CreateAccount']) && $this->accountCreationOffered()) {
            $password = (string) ($data['Password']['_Password'] ?? '');
            $member = CustomerService::singleton()->register([
                'Email' => (string) ($data['Email'] ?? ''),
                'FirstName' => (string) ($data['BillingFirstName'] ?? ''),
                'Surname' => (string) ($data['BillingSurname'] ?? ''),
                'Password' => $password,
            ], $registerResult);
            if (!$member) {
                $fieldResult = ValidationResult::create();
                foreach ($registerResult->getMessages() as $message) {
                    $fieldResult->addFieldError($message['fieldName'] ?: 'Password', $message['message']);
                }
                $form->setSessionValidationResult($fieldResult);
                $form->setSessionData(array_diff_key($form->getData(), ['Password' => true]));
                return $this->redirectBack();
            }
            CustomerService::singleton()->logIn($member->Email, $password, false, $this->getRequest());
            // The guest cart now belongs to the new customer.
            $cart = CartService::singleton()->current() ?: $cart;
        }

        try {
            $url = CheckoutService::singleton()->placeOrder(
                $cart,
                $data,
                (string) ($data['PaymentMethod'] ?? ''),
                $this->Link()
            );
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

    /**
     * Billing address prefill: the member's address from the account, or at
     * least the name.
     */
    protected function billingDefaults(?\SilverStripe\Security\Member $member): array|Address|null
    {
        if (!$member) {
            return null;
        }
        if ($member->hasMethod('BillingAddress') && $member->BillingAddress()->exists()) {
            return $member->BillingAddress();
        }
        return ['FirstName' => $member->FirstName, 'Surname' => $member->Surname];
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

    /** Account creation is offered to guests if enabled and the account exists. */
    protected function accountCreationOffered(): bool
    {
        return !Security::getCurrentUser()
            && CheckoutService::config()->get('account_creation')
            && CheckoutLinks::singleton()->accountLink() !== null;
    }

    /**
     * A failed submission keeps the entries in the session to refill the
     * form; drop the password from them.
     */
    protected function forgetPassword(Form $form): void
    {
        $data = $form->getSessionData();
        if (is_array($data) && array_key_exists('Password', $data)) {
            unset($data['Password']);
            $form->setSessionData($data);
        }
    }

    /** "I have read the privacy policy" label, linking the page if configured. */
    protected function privacyLabel()
    {
        $link = CheckoutLinks::singleton()->privacyLink();
        $text = _t(__TRAIT__ . '.Privacy', 'Datenschutzerklärung');
        $a = $link
            ? '<a href="' . htmlspecialchars($link, ENT_QUOTES) . '" target="_blank" rel="noopener">' . htmlspecialchars($text) . '</a>'
            : htmlspecialchars($text);
        $html = _t(
            __TRAIT__ . '.AcceptPrivacy',
            'Ich habe die {privacy} zur Kenntnis genommen.',
            ['privacy' => $a]
        );
        return DBField::create_field('HTMLFragment', $html);
    }

    /** "I accept the terms" label, linking the legal pages that are configured. */
    protected function termsLabel()
    {
        $links = CheckoutLinks::singleton();
        $terms = $links->termsLink();
        $withdrawal = $links->withdrawalLink();
        $termsText = _t(__TRAIT__ . '.Terms', 'AGB');
        $withdrawalText = _t(__TRAIT__ . '.Withdrawal', 'Widerrufsbelehrung');
        $a = fn (?string $href, string $text) => $href
            ? '<a href="' . htmlspecialchars($href, ENT_QUOTES) . '" target="_blank" rel="noopener">' . htmlspecialchars($text) . '</a>'
            : htmlspecialchars($text);
        $html = _t(
            __TRAIT__ . '.AcceptTerms',
            'Ich habe die {terms} und die {withdrawal} gelesen und akzeptiere sie.',
            ['terms' => $a($terms, $termsText), 'withdrawal' => $a($withdrawal, $withdrawalText)]
        );
        return DBField::create_field('HTMLFragment', $html);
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
