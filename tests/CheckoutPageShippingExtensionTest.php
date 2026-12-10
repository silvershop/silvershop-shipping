<?php

namespace SilverShop\Shipping\Tests;

use SilverShop\Cart\ShoppingCart;
use SilverShop\Checkout\Step\Address as AddressStep;
use SilverShop\Checkout\Step\ContactDetails;
use SilverShop\Checkout\Step\Summary;
use SilverShop\Extension\SteppedCheckoutExtension;
use SilverShop\Model\Address;
use SilverShop\Model\Order;
use SilverShop\Page\CheckoutPage;
use SilverShop\Page\CheckoutPageController;
use SilverShop\Page\Product;
use SilverShop\Shipping\Checkout\Step\CheckoutStepShippingMethod;
use SilverShop\Shipping\Model\ShippingMethod;
use SilverShop\Shipping\Model\TableShippingMethod;
use SilverShop\Shipping\Model\TableShippingRate;
use SilverShop\Tests\ShopTestBootstrap;
use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\Session;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Model\ArrayData;

/**
 * The stepped checkout doesn't take an order without a shipping method that fits it.
 */
class CheckoutPageShippingExtensionTest extends SapphireTest
{
    protected static $fixture_file = 'Shop.yml';

    protected static $required_extensions = [
        CheckoutPageController::class => [
            SteppedCheckoutExtension::class,
            ContactDetails::class,
            AddressStep::class,
            CheckoutStepShippingMethod::class,
            Summary::class,
        ],
        Order::class => [
            CheckoutPageShippingExtensionTest_NoShippingNeeded::class,
        ],
    ];

    private const STEPS = [
        'contactdetails' => ContactDetails::class,
        'shippingaddress' => AddressStep::class,
        'shippingmethod' => CheckoutStepShippingMethod::class,
        'summary' => Summary::class,
    ];

    protected Order $cart;

    protected CheckoutPageController $checkout;

    protected ShippingMethod $letter;

    protected ShippingMethod $parcel;

    protected function setUp(): void
    {
        parent::setUp();
        ShopTestBootstrap::setConfiguration();
        CheckoutPage::config()->set('steps', self::STEPS);

        $this->objFromFixture(Product::class, 'socks')->publishSingle();
        $this->letter = $this->createMethod('Letter', 1, 4.95);
        $this->parcel = $this->createMethod('Parcel', 10, 8.15);

        $address = Address::create([
            'Address' => '1 Queen Street',
            'City' => 'Auckland',
            'State' => 'Auckland',
            'PostalCode' => '1010',
            'Country' => 'NZ',
        ]);
        $address->write();

        $this->cart = $this->objFromFixture(Order::class, 'cart');
        $this->cart->update(['FirstName' => 'Joe', 'Surname' => 'Bloggs', 'Email' => 'joe@example.com']);
        $this->cart->ShippingAddressID = $address->ID;
        $this->cart->BillingAddressID = $address->ID;
        $this->cart->write();
        $this->cart->calculate();
        ShoppingCart::singleton()->setCurrent($this->cart);

        $page = $this->objFromFixture(CheckoutPage::class, 'checkout');
        $page->publishSingle();
        $request = new HTTPRequest('GET', 'checkout');
        $request->setSession(new Session([]));
        $this->checkout = CheckoutPageController::create($page);
        $this->checkout->setRequest($request);
        $this->checkout->pushCurrent();
    }

    protected function tearDown(): void
    {
        if (Controller::curr() === $this->checkout) {
            $this->checkout->popCurrent();
        }
        parent::tearDown();
    }

    public function testStepIsUnfinishedWithoutAMethod(): void
    {
        $this->assertSame('shippingmethod', $this->checkout->getFirstIncompleteCheckoutStep());

        $this->cart->setShippingMethod($this->letter);
        $this->assertNull($this->checkout->getFirstIncompleteCheckoutStep());
    }

    public function testStepIsUnfinishedWhenTheMethodNoLongerFitsTheCart(): void
    {
        $this->cart->setShippingMethod($this->letter);
        $this->setQuantity(2);

        $this->assertSame('shippingmethod', $this->checkout->getFirstIncompleteCheckoutStep());
    }

    public function testStepIsUnfinishedWhenNoMethodIsOffered(): void
    {
        $this->setQuantity(11);

        $this->assertFalse($this->cart->getShippingEstimates()->exists());
        $this->assertSame('shippingmethod', $this->checkout->getFirstIncompleteCheckoutStep());
    }

    public function testShopWithoutEnabledMethodsIsNotAffected(): void
    {
        foreach (ShippingMethod::get() as $method) {
            $method->Enabled = false;
            $method->write();
        }

        $this->assertNull($this->checkout->getFirstIncompleteCheckoutStep());
    }

    public function testOrderThatNeedsNoShipping(): void
    {
        $this->cart->Notes = 'only downloads';

        $this->assertNull($this->checkout->getFirstIncompleteCheckoutStep());
    }

    public function testCheckoutWithoutTheStepIsNotAffected(): void
    {
        $steps = self::STEPS;
        unset($steps['shippingmethod']);
        CheckoutPage::config()->set('steps', $steps);

        $this->assertNull($this->checkout->getFirstIncompleteCheckoutStep());
    }

    public function testFirstUnfinishedStepWins(): void
    {
        $this->cart->Email = '';
        $this->assertSame('contactdetails', $this->checkout->getFirstIncompleteCheckoutStep());

        // core reports the payment method, but the shipping method comes first
        $steps = ['shippingmethod' => '', 'paymentmethod' => '', 'summary' => ''];
        $result = ArrayData::create(['Step' => 'paymentmethod']);
        $this->checkout->extend('updateFirstIncompleteCheckoutStep', $result, $this->cart, $steps);
        $this->assertSame('shippingmethod', $result->getField('Step'));
    }

    public function testConfirmingTheOrderGoesBackToTheStep(): void
    {
        $form = $this->checkout->ConfirmationForm();
        $response = $form->checkoutSubmit([], $form);

        $this->assertStringEndsWith('/checkout/shippingmethod', (string) $response->getHeader('Location'));
        $this->assertTrue(Order::get()->byID($this->cart->ID)->IsCart());
    }

    public function testSubmittingTheStepWithoutAMethodStaysThere(): void
    {
        $form = $this->checkout->ShippingMethodForm();
        $response = $this->checkout->setShippingMethod([], $form);

        $this->assertStringEndsWith('/checkout/shippingmethod', (string) $response->getHeader('Location'));
        $this->assertNotEmpty($form->getSessionValidationResult()?->getMessages());
    }

    public function testSubmittingTheStepWithAMethodContinues(): void
    {
        $form = $this->checkout->ShippingMethodForm();
        $response = $this->checkout->setShippingMethod(['ShippingMethodID' => $this->parcel->ID], $form);

        $this->assertStringEndsWith('/checkout/summary', (string) $response->getHeader('Location'));
        $this->assertEquals($this->parcel->ID, $this->cart->ShippingMethodID);
    }

    private function createMethod(string $name, int $maxQuantity, float $price): ShippingMethod
    {
        $method = TableShippingMethod::create(['Name' => $name, 'Enabled' => true]);
        $method->write();
        $rate = TableShippingRate::create(['Country' => '*', 'QuantityMax' => $maxQuantity, 'Rate' => $price]);
        $rate->write();
        $method->Rates()->add($rate);

        return $method;
    }

    private function setQuantity(int $quantity): void
    {
        $item = $this->cart->Items()->first();
        $item->Quantity = $quantity;
        $item->write();
        $this->cart->calculate();
    }
}
