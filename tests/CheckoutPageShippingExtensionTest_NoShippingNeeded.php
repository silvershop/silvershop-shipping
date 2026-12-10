<?php

namespace SilverShop\Shipping\Tests;

use SilverShop\Model\Order;
use SilverStripe\Core\Extension;
use SilverStripe\Dev\TestOnly;

/**
 * An order that doesn't need shipping, when its notes say so.
 *
 * @extends Extension<Order>
 */
class CheckoutPageShippingExtensionTest_NoShippingNeeded extends Extension implements TestOnly
{
    protected function updateNeedsShippingMethod(bool &$needed): void
    {
        if ($this->getOwner()->Notes === 'only downloads') {
            $needed = false;
        }
    }
}
