<?php

namespace SilverShop\Shipping\Extension;

use SilverShop\Model\Order;
use SilverShop\Page\CheckoutPageController;
use SilverStripe\Core\Extension;
use SilverStripe\Model\ArrayData;

/**
 * Makes the shipping method step of the stepped checkout required. Core checks the other steps before it shows the
 * summary and before it takes the order, but doesn't know the shipping method. Without this check an order with no
 * method, or with one that no longer fits the cart or address, is placed without shipping costs.
 *
 * @extends Extension<CheckoutPageController&static>
 */
class CheckoutPageShippingExtension extends Extension
{
    protected function updateFirstIncompleteCheckoutStep(ArrayData $stepResult, Order $order, array $steps): void
    {
        if (!isset($steps['shippingmethod'])) {
            return;
        }

        // keep an unfinished step that comes before the shipping method
        $names = array_keys($steps);
        $step = $stepResult->getField('Step');
        if ($step && array_search($step, $names, true) < array_search('shippingmethod', $names, true)) {
            return;
        }

        if ($order->needsShippingMethod()) {
            $stepResult->setField('Step', 'shippingmethod');
        }
    }
}
