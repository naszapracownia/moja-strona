<?php

class AllegroOrderSynchronizer
{
    /** @var AllegroIntegration */
    protected $module;

    public function __construct(AllegroIntegration $module)
    {
        $this->module = $module;
    }

    public function synchronize()
    {
        require_once __DIR__ . '/AllegroTokenRepository.php';
        require_once __DIR__ . '/AllegroApiClient.php';

        $repository = new AllegroTokenRepository();
        $token = $repository->getLatest();

        if (!$token || empty($token['access_token'])) {
            $this->module->log('orders', 'No access token available for synchronization');
            return;
        }

        $apiClient = new AllegroApiClient($this->module);

        try {
            $ordersResponse = $apiClient->getOrders($token['access_token'], [
                'status' => 'READY_FOR_PROCESSING',
                'fulfillment.status' => 'READY_FOR_PROCESSING',
                'limit' => 20,
            ]);
        } catch (Exception $e) {
            $this->module->log('orders_error', $e->getMessage());
            return;
        }

        if (empty($ordersResponse['checkoutForms'])) {
            $this->module->log('orders', 'No new orders returned');
            return;
        }

        foreach ($ordersResponse['checkoutForms'] as $form) {
            $this->processCheckoutForm($form);
        }
    }

    protected function processCheckoutForm(array $checkoutForm)
    {
        $externalId = pSQL($checkoutForm['id']);
        if ($this->orderExists($externalId)) {
            return;
        }

        $customer = $this->resolveCustomer($checkoutForm);
        $deliveryAddress = $this->resolveAddress($checkoutForm, $customer);
        $invoiceAddress = $this->resolveInvoiceAddress($checkoutForm, $customer, $deliveryAddress);
        $cart = $this->createCart($customer, $deliveryAddress, $invoiceAddress, $checkoutForm);

        $statusId = $this->mapOrderStatus($checkoutForm);
        $totalToPay = (float) $checkoutForm['summary']['totalToPay']['amount'];

        try {
            $this->module->validateOrder(
                (int) $cart->id,
                $statusId,
                $totalToPay,
                'Allegro',
                null,
                ['transaction_id' => $externalId],
                null,
                false,
                $customer->secure_key
            );

            $idOrder = (int) $this->module->currentOrder;
            if ($idOrder) {
                Db::getInstance()->insert('allegro_orders', [
                    'allegro_id' => pSQL($externalId),
                    'id_order' => $idOrder,
                    'date_add' => date('Y-m-d H:i:s'),
                ]);

                $this->module->log('orders', 'Created order ' . $idOrder . ' from Allegro ' . $externalId, [
                    'allegro_id' => $externalId,
                    'id_order' => $idOrder,
                ]);
            }
        } catch (Exception $e) {
            $this->module->log('orders_error', $e->getMessage(), $checkoutForm);
        }
    }

    protected function orderExists($externalId)
    {
        return (bool) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'allegro_orders` WHERE `allegro_id` =  . pSQL($externalId) . '
        );
    }

    protected function resolveCustomer(array $checkoutForm)
    {
        $email = $checkoutForm['buyer']['email'];
        $customer = new Customer();
        $customerId = (int) Customer::customerExists($email, true);
        if ($customerId) {
            $customer = new Customer($customerId);
        } else {
            $customer->firstname = Tools::substr($checkoutForm['buyer']['firstName'] ?: 'Allegro', 0, 32);
            $customer->lastname = Tools::substr($checkoutForm['buyer']['lastName'] ?: 'Customer', 0, 32);
            $customer->email = $email;
            $customer->passwd = Tools::encrypt(Tools::passwdGen());
            $customer->active = 1;
            $customer->id_lang = (int) Configuration::get('PS_LANG_DEFAULT');
            $customer->add();
        }

        return $customer;
    }

    protected function resolveAddress(array $checkoutForm, Customer $customer)
    {
        $address = new Address();
        $address->id_customer = (int) $customer->id;
        $address->alias = $this->module->l('Allegro Delivery');
        $address->firstname = Tools::substr($checkoutForm['delivery']['address']['firstName'] ?: $customer->firstname, 0, 32);
        $address->lastname = Tools::substr($checkoutForm['delivery']['address']['lastName'] ?: $customer->lastname, 0, 32);
        $address->address1 = Tools::substr($checkoutForm['delivery']['address']['street'] ?? 'Unknown', 0, 128);
        $address->postcode = Tools::substr($checkoutForm['delivery']['address']['zipCode'] ?? '00-000', 0, 12);
        $address->city = Tools::substr($checkoutForm['delivery']['address']['city'] ?? 'Unknown', 0, 64);
        $address->phone = Tools::substr($checkoutForm['buyer']['phoneNumber'] ?? '', 0, 16);
        $address->id_country = (int) Country::getByIso($checkoutForm['delivery']['address']['countryCode'] ?? 'PL');
        if (!$address->id_country) {
            $address->id_country = (int) Configuration::get('PS_COUNTRY_DEFAULT');
        }

        $address->save();
        return $address;
    }

    protected function resolveInvoiceAddress(array $checkoutForm, Customer $customer, Address $deliveryAddress)
    {
        if (empty($checkoutForm['invoice']['address'])) {
            return $deliveryAddress;
        }

        $invoice = $checkoutForm['invoice']['address'];
        $address = new Address();
        $address->id_customer = (int) $customer->id;
        $address->alias = $this->module->l('Allegro Invoice');
        $address->firstname = Tools::substr($invoice['firstName'] ?: $customer->firstname, 0, 32);
        $address->lastname = Tools::substr($invoice['lastName'] ?: $customer->lastname, 0, 32);
        $address->address1 = Tools::substr($invoice['street'] ?? 'Unknown', 0, 128);
        $address->postcode = Tools::substr($invoice['zipCode'] ?? '00-000', 0, 12);
        $address->city = Tools::substr($invoice['city'] ?? 'Unknown', 0, 64);
        $address->phone = Tools::substr($checkoutForm['buyer']['phoneNumber'] ?? '', 0, 16);
        $address->id_country = (int) Country::getByIso($invoice['countryCode'] ?? 'PL');
        if (!$address->id_country) {
            $address->id_country = (int) Configuration::get('PS_COUNTRY_DEFAULT');
        }

        $address->save();
        return $address;
    }

    protected function createCart(Customer $customer, Address $deliveryAddress, Address $invoiceAddress, array $checkoutForm)
    {
        $cart = new Cart();
        $cart->id_customer = (int) $customer->id;
        $cart->id_address_delivery = (int) $deliveryAddress->id;
        $cart->id_address_invoice = (int) $invoiceAddress->id;
        $cart->id_currency = (int) Currency::getIdByIsoCode($checkoutForm['summary']['totalToPay']['currency']);
        if (!$cart->id_currency) {
            $cart->id_currency = (int) Configuration::get('PS_CURRENCY_DEFAULT');
        }
        $cart->id_carrier = (int) Configuration::get('PS_CARRIER_DEFAULT');
        $cart->secure_key = $customer->secure_key;
        $cart->save();

        if (!empty($checkoutForm['lineItems'])) {
            foreach ($checkoutForm['lineItems'] as $item) {
                $product = $this->resolveProduct($item);
                $quantity = (int) $item['quantity'];

                if ($product) {
                    $cart->updateQty($quantity, (int) $product->id, null, false, 'up', 0, null, true, true);
                }
            }
        }

        return $cart;
    }

    protected function resolveProduct(array $lineItem)
    {
        $sku = $lineItem['offer']['external'] ?? null;
        if ($sku && ($id = (int) Product::getIdByReference($sku))) {
            return new Product($id);
        }

        $name = $lineItem['offer']['name'];
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT');
        $product = new Product();
        $product->name = [$idLang => $name];
        $product->link_rewrite = [$idLang => Tools::link_rewrite($name)];
        $product->price = (float) $lineItem['price']['amount'];
        $product->reference = $sku ?: 'ALLEGRO-' . $lineItem['id'];
        $product->active = 0;
        $product->id_tax_rules_group = 0;
        $product->add();

        return $product;
    }

    protected function mapOrderStatus(array $checkoutForm)
    {
        $status = $checkoutForm['status'] ?? 'READY_FOR_PROCESSING';
        $psStatus = (int) Db::getInstance()->getValue('SELECT `ps_status` FROM `' . _DB_PREFIX_ . 'allegro_status_mapping` WHERE `allegro_status` = "' . pSQL($status) . '"');
        if (!$psStatus) {
            $psStatus = (int) Configuration::get('PS_OS_PAYMENT');
        }

        return $psStatus;
    }
}
