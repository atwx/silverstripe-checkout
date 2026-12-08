<?php

namespace Atwx\Checkout\Component;

use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Service\CheckoutLinks;
use Atwx\Checkout\Service\CheckoutService;
use Atwx\Checkout\Service\CustomerService;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\CompositeField;
use SilverStripe\Forms\ConfirmedPasswordField;
use SilverStripe\Security\Member;

/**
 * Lets a guest create a customer account with the order (CreateAccount,
 * Password). Offered when CheckoutService.account_creation is on and the
 * customer account exists. The account is created inside the transaction
 * that places the order, so a refused order leaves no account behind; the
 * customer is logged in once the order is placed.
 */
class AccountComponent extends CheckoutComponent
{
    public function isActive(CheckoutContext $context): bool
    {
        return $context->isGuest()
            && CheckoutService::config()->get('account_creation')
            && CheckoutLinks::singleton()->accountLink() !== null;
    }

    protected function getFields(CheckoutContext $context): array
    {
        return [
            CheckboxField::create(
                'CreateAccount',
                _t(self::class . '.CreateAccount', 'Kundenkonto anlegen (für schnellere Bestellungen und eine Übersicht Ihrer Bestellungen)')
            ),
            CompositeField::create(
                ConfirmedPasswordField::create('Password', _t(self::class . '.Password', 'Passwort'))->setCanBeEmpty(true)
            )->setName('AccountFields')->addExtraClass('checkout-account-fields'),
        ];
    }

    protected function validateData(array $data, CheckoutContext $context, ValidationResult $result): void
    {
        if (empty($data['CreateAccount'])) {
            return;
        }
        if ($this->password($data) === '') {
            $result->addFieldError('Password', _t(self::class . '.PasswordRequired', 'Bitte wählen Sie ein Passwort für Ihr Kundenkonto.'), ValidationResult::TYPE_ERROR, 'required');
        }
        $email = self::value($data, 'Email');
        if ($email !== '' && Member::get()->filter('Email', $email)->exists()) {
            $result->addFieldError('Email', _t(
                self::class . '.EmailTaken',
                'Mit dieser E-Mail-Adresse gibt es schon ein Kundenkonto. Bitte melden Sie sich an oder bestellen Sie ohne Kundenkonto.'
            ));
        }
    }

    protected function applyData(Order $cart, array $data, CheckoutContext $context): void
    {
        if (empty($data['CreateAccount'])) {
            return;
        }
        $prefix = BillingAddressComponent::PREFIX;
        $member = CustomerService::singleton()->register([
            'Email' => self::value($data, 'Email'),
            'FirstName' => self::value($data, $prefix . 'FirstName'),
            'Surname' => self::value($data, $prefix . 'Surname'),
            'Password' => $this->password($data),
        ], $registerResult);
        if (!$member) {
            $result = ValidationResult::create();
            foreach ($registerResult->getMessages() as $message) {
                $result->addFieldError($message['fieldName'] ?: 'Password', $message['message']);
            }
            throw new ValidationException($result);
        }
        $context->member = $member;
        $context->values['account_created'] = true;
    }

    protected function afterPlaced(Order $order, array $data, CheckoutContext $context): void
    {
        if (empty($context->values['account_created']) || !$context->request || !$context->member) {
            return;
        }
        CustomerService::singleton()->logIn($context->member->Email, $this->password($data), false, $context->request);
    }

    public function filterSessionData(array $data): array
    {
        unset($data['Password']);
        return $data;
    }

    private function password(array $data): string
    {
        $password = $data['Password'] ?? '';
        if (is_array($password)) {
            $password = $password['_Password'] ?? '';
        }
        return (string) $password;
    }
}
