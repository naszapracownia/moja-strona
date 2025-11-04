<?php

class AllegrointegrationOauthcallbackModuleFrontController extends ModuleFrontController
{
    public function initContent()
    {
        parent::initContent();

        $status = 'error';
        $message = $this->module->l('Authorization failed.');

        $code = Tools::getValue('code');
        $error = Tools::getValue('error');

        if ($error) {
            $message = sprintf($this->module->l('Authorization error: %s'), Tools::safeOutput($error));
        } elseif ($code) {
            require_once _PS_MODULE_DIR_ . 'allegrointegration/classes/AllegroApiClient.php';
            require_once _PS_MODULE_DIR_ . 'allegrointegration/classes/AllegroTokenRepository.php';

            $apiClient = new AllegroApiClient($this->module);
            $repository = new AllegroTokenRepository();

            try {
                $tokenData = $apiClient->requestToken($code);
                $repository->save($tokenData);
                $this->module->log('token', 'Received access token from Allegro');
                $status = 'success';
                $message = $this->module->l('Authorization completed successfully. You can close this window.');
            } catch (Exception $e) {
                $this->module->log('token_error', $e->getMessage());
                $message = $e->getMessage();
            }
        }

        $this->context->smarty->assign([
            'status' => $status,
            'message' => $message,
        ]);

        $this->setTemplate('module:allegrointegration/views/templates/front/oauthcallback.tpl');
    }
}
