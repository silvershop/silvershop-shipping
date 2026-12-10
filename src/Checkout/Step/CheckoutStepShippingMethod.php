<?php

namespace SilverShop\Shipping\Checkout\Step;

use SilverShop\Checkout\Step\CheckoutStep;
use SilverShop\Cart\ShoppingCart;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\OptionsetField;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\FormAction;
use SilverStripe\Forms\Form;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverShop\Shipping\Model\ShippingMethod;

/**
 * Gives methods to ship by, based on previously given address and order items.
 */
class CheckoutStepShippingMethod extends CheckoutStep
{
    private static array $allowed_actions = [
        'shippingmethod',
        'ShippingMethodForm'
    ];

    public function shippingmethod(): array
    {
        $form = $this->ShippingMethodForm();
        $cart = ShoppingCart::singleton()->current();

        if ($cart->ShippingMethodID) {
            $form->loadDataFrom($cart);
        }

        return [
            'OrderForm' => $form
        ];
    }

    public function ShippingMethodForm(): ?Form
    {
        $order = $this->owner->Cart();

        if (!$order) {
            return null;
        }

        $estimates = $order->getShippingEstimates();
        $fields = FieldList::create();

        if ($estimates->exists()) {
            // if there is only one option then automatically select the option
            if ($estimates->count() === 1) {
                $order->setShippingMethod($estimates->First());
            }

            // Render each option label as HTML so a getTitle() containing markup (e.g. a currency
            // entity, or markup added via the updateTitle extension hook) is not escaped by SS6's
            // OptionsetField, which escapes string labels (SS4 did not). ShippingMethod::getTitle()
            // already HTML-escapes the free-text Name/Description fields, so only trusted
            // (config/developer-controlled) markup reaches the DBHTMLText value here.
            $source = [];
            foreach ($estimates as $shippingMethod) {
                $source[$shippingMethod->ID] = DBHTMLText::create()->setValue($shippingMethod->getTitle());
            }

            $fields->push(
                OptionsetField::create(
                    "ShippingMethodID",
                    _t('CheckoutStep_ShippingMethod.ShippingOptions', 'Shipping Options'),
                    $source,
                    $estimates->First()->ID
                )
            );
        } else {
            $fields->push(
                LiteralField::create(
                    "NoShippingMethods",
                    _t(
                        'CheckoutStep_ShippingMethod.NoShippingMethods',
                        '<p class=\"message warning\">There are no shipping methods available</p>'
                    )
                )
            );
        }

        $actions = FieldList::create(
            FormAction::create(
                "setShippingMethod",
                _t('SilverShop\Checkout\Step\CheckoutStep.Continue', 'Continue')
            )
        );

        $form = Form::create($this->owner, "ShippingMethodForm", $fields, $actions);
        $this->owner->extend('updateShippingMethodForm', $form);

        return $form;
    }

    public function setShippingMethod($data, $form)
    {
        $order = $this->owner->Cart();
        $option = null;

        if (isset($data['ShippingMethodID']) && is_numeric($data['ShippingMethodID'])) {
            // only accept one of the methods offered for this order, never an arbitrary ID
            $option = $order->getShippingEstimates()->find('ID', (int) $data['ShippingMethodID']);

            if ($option instanceof ShippingMethod) {
                $order->setShippingMethod($option);
            }
        }

        $this->owner->extend('onSetShippingMethod', $order, $data, $form);

        // perform write to store changes
        $order->calculate();
        $order->write();

        // stay on this step without a method; when none are offered the form already says so
        if ($order->needsShippingMethod()) {
            if ($order->getShippingEstimates()->exists()) {
                $form->sessionMessage(
                    _t('ShippingCheckoutComponent.ShippingMethodNotProvidedMessage', 'Shipping method not provided')
                );
            }

            return $this->owner->redirect($this->owner->Link('shippingmethod'));
        }

        return $this->owner->redirect($this->NextStepLink());
    }
}
