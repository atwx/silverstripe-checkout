<?php

namespace Atwx\Checkout\Control;

use Atwx\Checkout\Forms\AddressFields;
use Atwx\Checkout\Model\Address;
use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Service\CustomerService;
use SilverStripe\Control\Director;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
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
use SilverStripe\Forms\PasswordField;
use SilverStripe\Forms\TextField;
use SilverStripe\Forms\Validation\RequiredFieldsValidator;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;
use SilverStripe\Security\SecurityToken;

/**
 * The customer account for any controller:
 *
 *   <link>              login (guests) or overview with the latest orders
 *   <link>/register     create an account
 *   <link>/orders       all orders, <link>/order/<id> one order
 *   <link>/addresses    billing and shipping address (prefilled in the checkout)
 *   <link>/profile      name and email; password via the framework's reset flow
 *   POST <link>/logout
 *
 * Used by AccountController (/checkout/account, without the CMS) and the
 * AccountPage page type. Every action renders the controller's template with
 * $Mode (login, register, overview, orders, order, addresses, profile); the
 * body is Atwx/Checkout/Includes/AccountContent.
 *
 * Hooks on the controller: updateAccountLoginForm($form), updateAccountRegisterForm($form)
 */
trait AccountPageControllerTrait
{
    public function index(HTTPRequest $request)
    {
        $member = Security::getCurrentUser();
        if (!$member) {
            return $this->accountView('index', 'login', ['Title' => _t(__TRAIT__ . '.LoginTitle', 'Anmelden')]);
        }
        return $this->accountView('index', 'overview', [
            'Title' => _t(__TRAIT__ . '.AccountTitle', 'Mein Kundenkonto'),
            'Orders' => $member->hasMethod('ShopOrders') ? $member->ShopOrders()->limit(5) : null,
        ]);
    }

    public function register(HTTPRequest $request)
    {
        if (Security::getCurrentUser()) {
            return $this->redirect($this->Link());
        }
        return $this->accountView('register', 'register', ['Title' => _t(__TRAIT__ . '.RegisterTitle', 'Kundenkonto anlegen')]);
    }

    public function orders(HTTPRequest $request)
    {
        if (!$member = Security::getCurrentUser()) {
            return $this->redirectToLogin();
        }
        return $this->accountView('orders', 'orders', [
            'Title' => _t(__TRAIT__ . '.OrdersTitle', 'Meine Bestellungen'),
            'Orders' => $member->ShopOrders(),
        ]);
    }

    public function order(HTTPRequest $request)
    {
        if (!$member = Security::getCurrentUser()) {
            return $this->redirectToLogin();
        }
        $order = $member->ShopOrders()->byID((int) $request->param('ID'));
        if (!$order) {
            return $this->httpError(404);
        }
        return $this->accountView('order', 'order', [
            'Title' => _t(__TRAIT__ . '.OrderTitle', 'Bestellung {number}', ['number' => $order->OrderNumber]),
            'Order' => $order,
        ]);
    }

    public function addresses(HTTPRequest $request)
    {
        if (!Security::getCurrentUser()) {
            return $this->redirectToLogin();
        }
        return $this->accountView('addresses', 'addresses', ['Title' => _t(__TRAIT__ . '.AddressesTitle', 'Meine Adressen')]);
    }

    public function profile(HTTPRequest $request)
    {
        if (!Security::getCurrentUser()) {
            return $this->redirectToLogin();
        }
        return $this->accountView('profile', 'profile', [
            'Title' => _t(__TRAIT__ . '.ProfileTitle', 'Meine Daten'),
            'ChangePasswordLink' => Security::singleton()->Link('changepassword'),
        ]);
    }

    public function logout(HTTPRequest $request): HTTPResponse
    {
        if ($request->isPOST() && SecurityToken::inst()->checkRequest($request)) {
            CustomerService::singleton()->logOut($request);
        }
        return $this->redirect($this->Link());
    }

    // Forms

    public function LoginForm(): Form
    {
        $fields = FieldList::create(
            EmailField::create('Email', _t(__TRAIT__ . '.Email', 'E-Mail')),
            PasswordField::create('Password', _t(__TRAIT__ . '.Password', 'Passwort')),
            CheckboxField::create('Remember', _t(__TRAIT__ . '.Remember', 'Angemeldet bleiben')),
            HiddenField::create('BackURL', '', $this->getRequest()->requestVar('BackURL'))
        );
        $actions = FieldList::create(
            FormAction::create('doLogin', _t(__TRAIT__ . '.Login', 'Anmelden'))->addExtraClass('checkout-button')
        );
        $form = Form::create($this, 'LoginForm', $fields, $actions, RequiredFieldsValidator::create('Email', 'Password'));
        $form->addExtraClass('checkout-form checkout-account-form');
        $this->extend('updateAccountLoginForm', $form);
        return $form;
    }

    public function doLogin(array $data, Form $form): HTTPResponse
    {
        $member = CustomerService::singleton()->logIn(
            (string) ($data['Email'] ?? ''),
            (string) ($data['Password'] ?? ''),
            !empty($data['Remember']),
            $this->getRequest(),
            $result
        );
        if (!$member) {
            $messages = $result ? array_column($result->getMessages(), 'message') : [];
            $form->sessionMessage(
                $messages ? implode(' ', $messages) : _t(__TRAIT__ . '.LoginFailed', 'E-Mail-Adresse oder Passwort ist falsch.'),
                ValidationResult::TYPE_ERROR
            );
            return $this->redirectBack();
        }
        $back = (string) ($data['BackURL'] ?? '');
        return $this->redirect($back && Director::is_site_url($back) ? $back : $this->Link());
    }

    public function RegisterForm(): Form
    {
        $fields = FieldList::create(
            TextField::create('FirstName', _t(__TRAIT__ . '.FirstName', 'Vorname')),
            TextField::create('Surname', _t(__TRAIT__ . '.Surname', 'Nachname')),
            EmailField::create('Email', _t(__TRAIT__ . '.Email', 'E-Mail')),
            ConfirmedPasswordField::create('Password', _t(__TRAIT__ . '.Password', 'Passwort')),
            HiddenField::create('BackURL', '', $this->getRequest()->requestVar('BackURL'))
        );
        $actions = FieldList::create(
            FormAction::create('doRegister', _t(__TRAIT__ . '.Register', 'Konto anlegen'))->addExtraClass('checkout-button')
        );
        $form = Form::create($this, 'RegisterForm', $fields, $actions, RequiredFieldsValidator::create('FirstName', 'Surname', 'Email', 'Password'));
        $form->addExtraClass('checkout-form checkout-account-form');
        $this->extend('updateAccountRegisterForm', $form);
        return $form;
    }

    public function doRegister(array $data, Form $form): HTTPResponse
    {
        $password = $data['Password']['_Password'] ?? ($data['Password'] ?? '');
        $member = CustomerService::singleton()->register([
            'Email' => (string) ($data['Email'] ?? ''),
            'FirstName' => (string) ($data['FirstName'] ?? ''),
            'Surname' => (string) ($data['Surname'] ?? ''),
            'Password' => (string) $password,
        ], $result);
        if (!$member) {
            $form->setSessionValidationResult($this->forField($result, 'Password'));
            // Keep the entries, but never the password in the session.
            $form->setSessionData(array_diff_key($form->getData(), ['Password' => true]));
            return $this->redirectBack();
        }
        CustomerService::singleton()->logIn($member->Email, (string) $password, false, $this->getRequest());
        $back = (string) ($data['BackURL'] ?? '');
        return $this->redirect($back && Director::is_site_url($back) ? $back : $this->Link());
    }

    public function AddressForm(): ?Form
    {
        $member = Security::getCurrentUser();
        if (!$member) {
            return null;
        }
        $fields = FieldList::create(array_merge(
            [HeaderField::create('BillingHeader', _t(__TRAIT__ . '.BillingAddress', 'Rechnungsadresse'), 2)],
            AddressFields::create('Billing', $member->BillingAddress()->exists()
                ? $member->BillingAddress()
                : ['FirstName' => $member->FirstName, 'Surname' => $member->Surname]),
            [
                CheckboxField::create(
                    'SeparateShipping',
                    _t(__TRAIT__ . '.SeparateShipping', 'Abweichende Lieferadresse'),
                    $member->ShippingAddress()->exists()
                ),
                CompositeField::create(array_merge(
                    [HeaderField::create('ShippingHeader', _t(__TRAIT__ . '.ShippingAddress', 'Lieferadresse'), 2)],
                    AddressFields::create('Shipping', $member->ShippingAddress())
                ))->setName('ShippingFields')->addExtraClass('checkout-shipping'),
            ]
        ));
        $actions = FieldList::create(
            FormAction::create('doSaveAddresses', _t(__TRAIT__ . '.Save', 'Speichern'))->addExtraClass('checkout-button')
        );
        $form = Form::create($this, 'AddressForm', $fields, $actions, \Atwx\Checkout\Forms\CheckoutValidator::create(AddressFields::required('Billing')));
        $form->addExtraClass('checkout-form checkout-account-form');
        return $form;
    }

    public function doSaveAddresses(array $data, Form $form): HTTPResponse
    {
        $member = Security::getCurrentUser();
        if (!$member) {
            return $this->redirectToLogin();
        }
        $member->BillingAddressID = $this->saveAddress($member->BillingAddress(), $data, 'Billing')->ID;
        if (!empty($data['SeparateShipping'])) {
            $member->ShippingAddressID = $this->saveAddress($member->ShippingAddress(), $data, 'Shipping')->ID;
        } elseif ($member->ShippingAddress()->exists()) {
            $member->ShippingAddress()->delete();
            $member->ShippingAddressID = 0;
        }
        $member->write();
        $form->sessionMessage(_t(__TRAIT__ . '.Saved', 'Gespeichert.'), ValidationResult::TYPE_GOOD);
        return $this->redirect($this->Link('addresses'));
    }

    public function ProfileForm(): ?Form
    {
        $member = Security::getCurrentUser();
        if (!$member) {
            return null;
        }
        $fields = FieldList::create(
            TextField::create('FirstName', _t(__TRAIT__ . '.FirstName', 'Vorname'), $member->FirstName),
            TextField::create('Surname', _t(__TRAIT__ . '.Surname', 'Nachname'), $member->Surname),
            EmailField::create('Email', _t(__TRAIT__ . '.Email', 'E-Mail'), $member->Email),
            PasswordField::create('CurrentPassword', _t(__TRAIT__ . '.CurrentPassword', 'Aktuelles Passwort (zum Ändern der E-Mail-Adresse)'))
        );
        $actions = FieldList::create(
            FormAction::create('doSaveProfile', _t(__TRAIT__ . '.Save', 'Speichern'))->addExtraClass('checkout-button')
        );
        $form = Form::create($this, 'ProfileForm', $fields, $actions, RequiredFieldsValidator::create('FirstName', 'Surname', 'Email'));
        $form->addExtraClass('checkout-form checkout-account-form');
        return $form;
    }

    public function doSaveProfile(array $data, Form $form): HTTPResponse
    {
        $member = Security::getCurrentUser();
        if (!$member) {
            return $this->redirectToLogin();
        }
        $email = trim((string) ($data['Email'] ?? ''));
        $result = ValidationResult::create();
        if (strcasecmp($email, (string) $member->Email) !== 0) {
            // Changing the login needs the password, so a forgotten session cannot be taken over.
            $check = null;
            $ok = \SilverStripe\Core\Injector\Injector::inst()->create(\SilverStripe\Security\MemberAuthenticator\MemberAuthenticator::class)
                ->checkPassword($member, (string) ($data['CurrentPassword'] ?? ''), $check);
            if (!$ok->isValid()) {
                $result->addFieldError('CurrentPassword', _t(__TRAIT__ . '.WrongPassword', 'Das Passwort ist nicht richtig.'));
            } elseif (Member::get()->filter('Email', $email)->exclude('ID', $member->ID)->exists()) {
                $result->addFieldError('Email', _t(__TRAIT__ . '.EmailTaken', 'Diese E-Mail-Adresse wird schon verwendet.'));
            }
        }
        if (!$result->isValid()) {
            $form->setSessionValidationResult($result);
            $form->setSessionData(array_diff_key($form->getData(), ['CurrentPassword' => true]));
            return $this->redirectBack();
        }
        $member->FirstName = trim((string) $data['FirstName']);
        $member->Surname = trim((string) $data['Surname']);
        $member->Email = $email;
        $member->write();
        $form->sessionMessage(_t(__TRAIT__ . '.Saved', 'Gespeichert.'), ValidationResult::TYPE_GOOD);
        return $this->redirect($this->Link('profile'));
    }

    // Template helpers

    public function CurrentCustomer(): ?Member
    {
        return Security::getCurrentUser();
    }

    /** Link to the registration, keeping the BackURL (e.g. back to the checkout). */
    public function RegisterLink(): string
    {
        $back = (string) $this->getRequest()->getVar('BackURL');
        return $this->Link('register') . ($back && Director::is_site_url($back) ? '?BackURL=' . urlencode($back) : '');
    }

    public function LostPasswordLink(): string
    {
        return Security::lost_password_url();
    }

    public function AccountLogoutLink(): string
    {
        return $this->Link('logout');
    }

    // Internals

    protected function accountView(string $action, string $mode, array $data)
    {
        $data['Mode'] = $mode;
        return $this->customise($data)->renderWith($this->getViewer($action));
    }

    protected function redirectToLogin(): HTTPResponse
    {
        $back = Director::baseURL() . ltrim($this->getRequest()->getURL(true), '/');
        return $this->redirect($this->Link() . '?BackURL=' . urlencode($back));
    }

    private function saveAddress(Address $existing, array $data, string $prefix): Address
    {
        $address = $existing->exists() ? $existing : Address::create();
        $values = Address::fromData($data, $prefix);
        foreach (Address::FORM_FIELDS as $field) {
            $address->$field = $values->$field;
        }
        $address->write();
        return $address;
    }

    /** Password problems are reported on the password field, the rest as form messages. */
    private function forField(?ValidationResult $result, string $field): ValidationResult
    {
        $out = ValidationResult::create();
        foreach ($result?->getMessages() ?? [] as $message) {
            $out->addFieldMessage($message['fieldName'] ?: $field, $message['message'], $message['messageType'] ?? ValidationResult::TYPE_ERROR);
        }
        return $out;
    }
}
