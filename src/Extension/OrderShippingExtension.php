<?php

namespace SilverShop\Shipping\Extension;

use Exception;
use SilverShop\Model\Order;
use SilverShop\Shipping\Model\ShippingMethod;
use SilverShop\Shipping\Model\Zone;
use SilverShop\Shipping\ShippingEstimator;
use SilverShop\Shipping\ShippingPackage;
use SilverStripe\Core\Extension;
use SilverStripe\Model\List\ArrayList;

/**
 * @property float $ShippingTotal
 * @property int $ShippingMethodID
 * @method   ShippingMethod ShippingMethod()
 * @extends  Extension<Order&static>
 */
class OrderShippingExtension extends Extension
{
    private static array $db = [
        'ShippingTotal' => 'Currency'
    ];

    private static array $has_one = [
        'ShippingMethod' => ShippingMethod::class
    ];

    private static array $casting = [
        'TotalWithoutShipping' => 'Currency'
    ];

    public function TotalWithoutShipping(): int|float
    {
        return $this->owner->Total() - $this->owner->ShippingTotal;
    }

    /**
     * Create package, with total weight, dimensions, value, etc.
     */
    public function createShippingPackage(float $value = 0): ShippingPackage
    {
        $items = $this->owner->Items();

        if (!$items->exists()) {
            $package = ShippingPackage::create();
        } else {
            $weight = $items->Sum('Weight', true); //Sum is found on OrderItemList (Component Extension)
            $width = $items->Sum('Width', true);
            $height = $items->Sum('Height', true);
            $depth = $items->Sum('Depth', true);

            if ($value == 0) {
                $value = $this->owner->SubTotal();
            }
            $quantity = $items->Quantity();

            $package = ShippingPackage::create(
                $weight,
                [$height,$width,$depth],
                [
                    'value' => $value,
                    'quantity' => $quantity
                ]
            );
        }

        $this->owner->extend('updateShippingPackage', $package);

        return $package;
    }

    /**
     * Get shipping estimates.
     */
    public function getShippingEstimates(): ArrayList
    {
        $address = $this->owner->getShippingAddress();
        $estimator = ShippingEstimator::create($this->owner, $address);
        return $estimator->getEstimates();
    }

    /**
     * Whether a shipping method still has to be chosen: there is none on the order, or the chosen one is not offered
     * (any more) for its contents and address. Also true when no method is offered at all, as the order can't be
     * shipped then. Always false for a shop without enabled shipping methods.
     *
     * Use the updateNeedsShippingMethod hook for orders that don't need shipping, e.g. with only downloads.
     */
    public function needsShippingMethod(): bool
    {
        $order = $this->getOwner();
        $methods = ShippingEstimator::create($order)->getShippingMethods();
        $needed = $methods && $methods->exists()
            && !($order->ShippingMethodID && $order->getShippingEstimates()->find('ID', $order->ShippingMethodID));

        $order->extend('updateNeedsShippingMethod', $needed);

        return (bool) $needed;
    }

    /**
     * Set shipping method and shipping cost
     *
     * @param  $option ShippingMethod shipping option to set, and calculate shipping from
     * @return boolean sucess/failure of setting
     */
    public function setShippingMethod(ShippingMethod $option): bool
    {
        $package = $this->owner->createShippingPackage();

        if (!$package) {
            throw new Exception(_t("OrderShippingExtension.NoPackage", "Shipping package information not available"));
        }

        $address = $this->owner->getShippingAddress();

        if (!$address || !$address->exists() && $option->requiresAddress()) {
            throw new Exception(_t("OrderShippingExtension.NoAddress", "No address has been set"));
        }

        $rate = $option->calculateRate($package, $address);

        // a null rate means the method can't ship this package to this address
        if ($rate === null) {
            return false;
        }

        $this->owner->ShippingTotal = $rate;
        $this->owner->ShippingMethodID = $option->ID;
        $this->owner->write();

        return true;
    }

    public function onSetBillingAddress($address): static
    {
        if ($address) {
            Zone::cache_zone_ids($address);
        }

        return $this;
    }

    public function onSetShippingAddress($address): static
    {
        if ($address) {
            Zone::cache_zone_ids($address);
        }

        return $this;
    }
}
