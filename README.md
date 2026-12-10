# SilverShop - Shipping Module

[![Latest Stable Version](https://poser.pugx.org/silvershop/shipping/v/stable.png)](https://packagist.org/packages/silvershop/shipping)
[![Latest Unstable Version](https://poser.pugx.org/silvershop/shipping/v/unstable.png)](https://packagist.org/packages/silvershop/shipping)
[![CI](https://github.com/silvershop/silvershop-shipping/actions/workflows/ci.yml/badge.svg)](https://github.com/silvershop/silvershop-shipping/actions/workflows/ci.yml)
[![Code Coverage](https://scrutinizer-ci.com/g/silvershop/silvershop-shipping/badges/coverage.png?s=cae0140f6d9a99c35b20c23b8bbe88711d526246)](https://scrutinizer-ci.com/g/silvershop/silvershop-shipping/)
[![Scrutinizer Quality Score](https://scrutinizer-ci.com/g/silvershop/silvershop-shipping/badges/quality-score.png?s=802731e23565b5a7051b5622a56fccb7b764662a)](https://scrutinizer-ci.com/g/silvershop/silvershop-shipping/)
[![Total Downloads](https://poser.pugx.org/silvershop/shipping/downloads.png)](https://packagist.org/packages/silvershop/shipping)

Introduce shipping options to SilverShop

## Installation

```sh
composer require silvershop/shipping
```

Add the ShippingFrameWorkModifier to your modifiers config, eg:

```yaml
SilverShop\Model\Order:
  modifiers:
    - SilverShop\Shipping\ShippingFrameworkModifier
```

You need to use the new SteppedCheckout system to allow customers to set their
address before they choose their shipping method. To set up steps, including the
shippingmethod step, add the following to your mysite/_config/config.yml file:

```yaml
SilverShop\Page\CheckoutPage:
    steps:
        'membership': 'CheckoutStep_Membership'
        'contactdetails': 'CheckoutStep_ContactDetails'
        'shippingaddress': 'CheckoutStep_Address'
        'billingaddress': 'CheckoutStep_Address'
        'shippingmethod': 'CheckoutStep_ShippingMethod' #extra line for shipping method
        'paymentmethod': 'CheckoutStep_PaymentMethod'
        'summary': 'CheckoutStep_Summary'
```

If included, remove SteppedCheckout::setupSteps() from your _config.php file (SteppedCheckout::setupSteps() creates default checkout page steps no longer
needed with the above YAML entries).

With the `shippingmethod` step, an order can only be placed with a shipping method that is offered for its contents
and address. Without one the customer is sent back to that step. This also applies when no method is offered at all,
for example for a country you don't ship to. A shop without enabled shipping methods is not affected.

If some orders don't need shipping (for example only downloads), say so in an extension on `SilverShop\Model\Order`:

```php
protected function updateNeedsShippingMethod(bool &$needed): void
{
    if ($this->getOwner()->HasOnlyDownloads()) { // your own check
        $needed = false;
    }
}
```

To add the shipping estimation form to your CartPage template, add the following
somewhere on your CartPage.ss template:

```
    <% include ShippingEstimator %>
```

If you need some example tableshipping data to populate your site for testing/development,
you can run the task: `yoursite.tld/dev/tasks/PopulateTableShippingTask`

## Architecture

`ShippingPackage` is a class used to encapsulate shipping data including: weight, dimensions, value, quantity.

`ShippingMethod` is the base class for different types of shipping calculation.
These could either be flat rates, table based rates, or a

`TableShippingMethod` has many `TableShippingRate`, where `TableShippingRate extends RegionRestriction`.
Table shipping rates also have optional weight, volume, value, and quantity constraint fields.

`DistanceShippingMethod` has  many `DistanceShippingFare`, and requires the [shop_geocoding](https://github.com/silvershop/silvershop-geocoding) module to be present.

### Region Restrictions

The `RegionRestriction` class serves as a base class for providing regionalised restrictions.
Restrictions are specified by Country, State, and PostalCode. A value/rate can be given to each
restriction. To work the appropriate rate, query for all the matching restrictions, and sort
by cheapest.

The wildcard '*' means the restriction will match any region.
