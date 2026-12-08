<?php

namespace Atwx\Checkout\Control;

use Atwx\Checkout\Model\Order;
use Atwx\Checkout\Model\Withdrawal;
use Atwx\Checkout\Service\WithdrawalService;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Forms\EmailField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\FormAction;
use SilverStripe\Forms\TextareaField;
use SilverStripe\Forms\TextField;
use SilverStripe\Forms\Validation\RequiredFieldsValidator;
use SilverStripe\Security\Security;

/**
 * The withdrawal function ("Vertrag widerrufen") for any controller:
 *
 *   <link>             the declaration: name, email, order number, optionally
 *                      the items; sent with "Widerruf bestätigen"
 *                      (?order=<number> prefills the order, signed-in
 *                      customers get their name and email prefilled)
 *   <link>/received    the acknowledgment: content, date and time of receipt
 *
 * Used by WithdrawalController (/checkout/withdraw, without the CMS) and the
 * WithdrawalFormPage page type. Both render the controller's template with
 * $Mode (form, received); the body is Atwx/Checkout/Includes/WithdrawalContent.
 *
 * Hook on the controller: updateWithdrawalForm($form)
 */
trait WithdrawalPageControllerTrait
{
    public function index(HTTPRequest $request)
    {
        return $this->withdrawalView('index', 'form', [
            'Title' => $this->withdrawalTitle(),
        ]);
    }

    public function received(HTTPRequest $request)
    {
        $id = (int) $request->getSession()->get('Checkout.WithdrawalID');
        $withdrawal = $id ? Withdrawal::get()->byID($id) : null;
        if (!$withdrawal) {
            return $this->redirect($this->Link());
        }
        return $this->withdrawalView('received', 'received', [
            'Title' => _t(__TRAIT__ . '.ReceivedTitle', 'Widerruf eingegangen'),
            'Withdrawal' => $withdrawal,
        ]);
    }

    public function WithdrawalForm(): Form
    {
        $request = $this->getRequest();
        $member = Security::getCurrentUser();
        $orderNumber = (string) $request->getVar('order');
        $order = $orderNumber !== '' && $member
            ? WithdrawalService::singleton()->matchOrder($orderNumber, '', $member)
            : null;

        $fields = FieldList::create(
            TextField::create('Name', _t(__TRAIT__ . '.Name', 'Ihr Name'), $member ? trim($member->FirstName . ' ' . $member->Surname) : null)
                ->setAttribute('autocomplete', 'name'),
            EmailField::create('Email', _t(__TRAIT__ . '.Email', 'E-Mail-Adresse für die Eingangsbestätigung'), $order?->CustomerEmail ?: $member?->Email)
                ->setAttribute('autocomplete', 'email'),
            TextField::create('OrderNumber', _t(__TRAIT__ . '.OrderNumber', 'Bestellnummer'), $orderNumber)
                ->setDescription(_t(__TRAIT__ . '.OrderNumberHelp', 'Steht in Ihrer Bestellbestätigung, z. B. {example}.', ['example' => $order?->OrderNumber ?: 'ORD-2026-00012'])),
            TextareaField::create('Items', _t(__TRAIT__ . '.Items', 'Nur einzelne Artikel widerrufen? (optional)'))
                ->setRows(3)
                ->setDescription(_t(__TRAIT__ . '.ItemsHelp', 'Leer lassen, wenn Sie die ganze Bestellung widerrufen.'))
        );
        $actions = FieldList::create(
            FormAction::create('doWithdraw', _t(__TRAIT__ . '.Confirm', 'Widerruf bestätigen'))->addExtraClass('checkout-button')
        );
        $form = Form::create($this, 'WithdrawalForm', $fields, $actions, RequiredFieldsValidator::create('Name', 'Email', 'OrderNumber'));
        $form->addExtraClass('checkout-form checkout-withdrawal-form');
        $this->extend('updateWithdrawalForm', $form);
        return $form;
    }

    public function doWithdraw(array $data, Form $form): HTTPResponse
    {
        $withdrawal = WithdrawalService::singleton()->declare($data, Security::getCurrentUser(), $result);
        if (!$withdrawal) {
            $form->setSessionValidationResult($result);
            $form->setSessionData($form->getData());
            return $this->redirectBack();
        }
        $this->getRequest()->getSession()->set('Checkout.WithdrawalID', $withdrawal->ID);
        return $this->redirect($this->Link('received'));
    }

    protected function withdrawalTitle(): string
    {
        return _t(__TRAIT__ . '.Title', 'Vertrag widerrufen');
    }

    protected function withdrawalView(string $action, string $mode, array $data)
    {
        $data['Mode'] = $mode;
        $this->getResponse()->addHeader('Cache-Control', 'no-store');
        return $this->customise($data)->renderWith($this->getViewer($action));
    }
}
