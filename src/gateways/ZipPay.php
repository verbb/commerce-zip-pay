<?php
namespace verbb\zippay\gateways;

use verbb\zippay\models\ZipItem;
use verbb\zippay\models\ZipItemBag;

use Craft;
use craft\helpers\App;
use craft\helpers\ArrayHelper;
use craft\helpers\Json;
use craft\helpers\UrlHelper;

use craft\commerce\Plugin as Commerce;
use craft\commerce\base\RequestResponseInterface;
use craft\commerce\elements\Order;
use craft\commerce\models\Transaction;
use craft\commerce\omnipay\base\OffsiteGateway;
use craft\commerce\records\Transaction as TransactionRecord;

use craft\web\Response;
use craft\web\View;

use Omnipay\ZipPay\RestGateway;
use Omnipay\ZipPay\Message\RestCaptureResponse;
use Omnipay\Common\CreditCard;
use Omnipay\Common\ItemBag;
use Omnipay\Common\Message\RequestInterface;
use Omnipay\Common\AbstractGateway;

class ZipPay extends OffsiteGateway
{
    // Properties
    // =========================================================================

    public ?string $apiKey = null;
    public bool $testMode = false;

    public bool $sendCartInfo = true;


    // Public Methods
    // =========================================================================

    public static function displayName(): string
    {
        return Craft::t('commerce-zip-pay', 'Zip Pay');
    }

    public function getSettingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('commerce-zip-pay/gateway', ['gateway' => $this]);
    }

    public function completeAuthorize(Transaction $transaction): RequestResponseInterface
    {
        $this->_redirectFailedResult($transaction);

        return parent::completeAuthorize($transaction);
    }

    public function supportsPurchase(): bool
    {
        // Zip has no separate purchase request. It's a checkout followed by a charge that captures the funds.
        return $this->supportsAuthorize();
    }

    public function supportsCompletePurchase(): bool
    {
        return $this->supportsCompleteAuthorize();
    }

    public function completePurchase(Transaction $transaction): RequestResponseInterface
    {
        $this->_redirectFailedResult($transaction);

        return parent::completePurchase($transaction);
    }

    public function capture(Transaction $transaction, string $reference): RequestResponseInterface
    {
        // Zip normally captures the funds when the customer returns, even when Commerce records an authorization.
        // Record that capture using the original charge, rather than asking Zip to capture the same funds again.
        $charge = Json::decodeIfJson($transaction->getParent()?->response);
        $state = is_array($charge) ? ($charge['state'] ?? null) : null;

        if ($state === 'captured' || $state === 'approved') {
            $request = $this->prepareCaptureRequest($this->createRequest($transaction), $reference);

            return $this->prepareResponse(new RestCaptureResponse($request, $charge, [], 200), $transaction);
        }

        return parent::capture($transaction, $reference);
    }


    // Protected Methods
    // =========================================================================

    protected function createGateway(): AbstractGateway
    {
        $gateway = static::createOmnipayGateway($this->getGatewayClassName());

        $gateway->setApiKey(App::parseEnv($this->apiKey));
        $gateway->setTestMode($this->testMode);

        return $gateway;
    }

    protected function createPaymentRequest(Transaction $transaction, ?CreditCard $card = null, ?ItemBag $itemBag = null): array
    {
        $request = parent::createPaymentRequest($transaction, $card, $itemBag);

        // Captures and refunds are made against the original Zip charge, which is the parent transaction's reference
        if (in_array($transaction->type, [TransactionRecord::TYPE_CAPTURE, TransactionRecord::TYPE_REFUND], true)) {
            $request['chargeId'] = $transaction->reference;
        }

        // Zip requires a reason for every refund, but the note is optional in Commerce
        if ($transaction->type === TransactionRecord::TYPE_REFUND) {
            $request['reason'] = $transaction->note ?: Craft::t('commerce-zip-pay', 'Refund');
        }

        return $request;
    }

    protected function preparePurchaseRequest(mixed $request): RequestInterface
    {
        return $this->prepareAuthorizeRequest($request);
    }

    protected function prepareCompletePurchaseRequest(mixed $request): RequestInterface
    {
        return $this->prepareCompleteAuthorizeRequest($request);
    }

    protected function prepareCompleteAuthorizeRequest($request): RequestInterface
    {
        // We need to attach these responses from ZipPay's authorize step
        $result = Craft::$app->getRequest()->getParam('result');

        $request['authorityType'] = 'checkout_id';
        $request['authorityValue'] = Craft::$app->getRequest()->getParam('checkoutId');
        $request['captureFunds'] = true;

        return parent::prepareCompleteAuthorizeRequest($request);
    }

    protected function getItemListForOrder(Order $order): array
    {
        $items = parent::getItemListForOrder($order);

        $discounts = [];

        // Zip can't handle negative line items, so check for discounts.
        foreach ($items as $key => $item) {
            $price = $item['price'] ?? null;

            if ($price !== null and $price < 0) {
                $discount = ArrayHelper::remove($items, $key);
                $discounts[] = $price;
            }
        }

        $items = array_values($items);

        // Subtract the discounts until we've used it up
        if ($discounts) {
            $totalDiscount = array_sum($discounts);

            // Start removing the discount for each line item
            foreach ($items as $key => $item) {
                if ($totalDiscount > 0) {
                    continue;
                }

                $adjustedPrice = $totalDiscount + $items[$key]['price'];

                // Watch if the line price goes into negative
                if ($adjustedPrice < 0) {
                    $adjustedPrice = 0;
                }

                // Update the total discount so we can keep removing
                $totalDiscount = $totalDiscount + $items[$key]['price'];

                // Update the item price
                $items[$key]['price'] = $adjustedPrice;
            }
        }

        return $items;
    }

    protected function getItemBagClassName(): string
    {
        return ZipItemBag::class;
    }

    protected function getGatewayClassName(): ?string
    {
        return '\\' . RestGateway::class;
    }


    // Private Methods
    // =========================================================================

    private function _redirectFailedResult(Transaction $transaction): void
    {
        // ZipPay doesn't support `cancelUrl` and tries to complete the payment. So check if the request param tells us if a failure.
        $result = Craft::$app->getRequest()->getParam('result');

        if ($result === 'cancelled' || $result === 'declined') {
            // Redirect back straight away
            Craft::$app->getResponse()->redirect($transaction->order->cancelUrl);
            Craft::$app->end();
        }
    }
}
