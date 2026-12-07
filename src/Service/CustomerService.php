<?php

namespace Atwx\Checkout\Service;

use Atwx\Checkout\Model\Address;
use Atwx\Checkout\Model\Order;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Security\Group;
use SilverStripe\Security\IdentityStore;
use SilverStripe\Security\Member;
use SilverStripe\Security\MemberAuthenticator\MemberAuthenticator;

/**
 * Customer accounts. Customers are members of their own group (customer_group)
 * without any CMS permission, so they are kept apart from the editors; staff
 * find them under Bestellungen › Kunden and can put them into discount groups.
 */
class CustomerService
{
    use Injectable;
    use Configurable;

    private static string $customer_group_code = 'shop-customers';

    private static string $customer_group_title = 'Shop-Kunden';

    /** The customer group, created on first use. */
    public function customerGroup(): Group
    {
        $code = (string) static::config()->get('customer_group_code');
        $group = Group::get()->filter('Code', $code)->first();
        if (!$group) {
            $group = Group::create([
                'Title' => (string) static::config()->get('customer_group_title'),
                'Code' => $code,
                'Description' => _t(self::class . '.GroupDescription', 'Kundenkonten des Shops (ohne Zugang zum CMS)'),
            ]);
            $group->write();
        }
        return $group;
    }

    /**
     * Create a customer account. On failure (e.g. password too weak, email
     * taken) the result is returned and nothing is written.
     *
     * @param array{Email: string, FirstName?: string, Surname?: string, Password: string} $data
     */
    public function register(array $data, ?ValidationResult &$result = null): ?Member
    {
        $result = ValidationResult::create();
        $email = trim((string) ($data['Email'] ?? ''));
        if (Member::get()->filter('Email', $email)->exists()) {
            $result->addFieldError('Email', _t(
                self::class . '.EmailTaken',
                'Mit dieser E-Mail-Adresse gibt es schon ein Konto. Bitte melden Sie sich an oder setzen Sie Ihr Passwort zurück.'
            ));
            return null;
        }
        $member = Member::create([
            'Email' => $email,
            'FirstName' => trim((string) ($data['FirstName'] ?? '')),
            'Surname' => trim((string) ($data['Surname'] ?? '')),
        ]);
        $result = $member->changePassword((string) ($data['Password'] ?? ''), false);
        if (!$result->isValid()) {
            return null;
        }
        $member->write();
        $member->Groups()->add($this->customerGroup());
        $member->extend('onShopCustomerRegistered');
        return $member;
    }

    /** Check email and password (with the framework's lockout rules) and log the member in. */
    public function logIn(string $email, string $password, bool $remember, HTTPRequest $request, ?ValidationResult &$result = null): ?Member
    {
        $member = Injector::inst()->create(MemberAuthenticator::class)->authenticate(
            ['Email' => trim($email), 'Password' => $password],
            $request,
            $result
        );
        if (!$member) {
            return null;
        }
        Injector::inst()->get(IdentityStore::class)->logIn($member, $remember, $request);
        return $member;
    }

    public function logOut(HTTPRequest $request): void
    {
        Injector::inst()->get(IdentityStore::class)->logOut($request);
    }

    /**
     * Keep the addresses of an order as the member's addresses, if the member
     * has none yet (first order). Later changes happen in the account.
     */
    public function rememberAddresses(Order $order): void
    {
        $member = $order->MemberID ? $order->Member() : null;
        if (!$member || !$member->exists() || !$member->hasExtension(\Atwx\Checkout\Extension\CustomerExtension::class)) {
            return;
        }
        if ($member->BillingAddressID || !$order->BillingAddressID) {
            return;
        }
        $member->BillingAddressID = $this->copy($order->BillingAddress())->ID;
        if ($order->ShippingAddressID) {
            $member->ShippingAddressID = $this->copy($order->ShippingAddress())->ID;
        }
        $member->write();
    }

    private function copy(Address $address): Address
    {
        $copy = $address->duplicate(false);
        $copy->write();
        return $copy;
    }
}
