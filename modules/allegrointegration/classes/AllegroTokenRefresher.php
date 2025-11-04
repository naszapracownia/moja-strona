<?php

class AllegroTokenRefresher
{
    /** @var AllegroIntegration */
    protected $module;

    public function __construct(AllegroIntegration $module)
    {
        $this->module = $module;
    }

    public function refreshToken()
    {
        require_once __DIR__ . '/AllegroTokenRepository.php';
        require_once __DIR__ . '/AllegroApiClient.php';

        $repository = new AllegroTokenRepository();
        $token = $repository->getLatest();
        if (!$token || empty($token['refresh_token'])) {
            $this->module->log('token', 'No refresh token available');
            return;
        }

        $apiClient = new AllegroApiClient($this->module);

        try {
            $response = $apiClient->refreshToken($token['refresh_token']);
            $repository->save($response);
            $this->module->log('token', 'Token refreshed successfully');
        } catch (Exception $e) {
            $this->module->log('token_error', $e->getMessage());
        }
    }
}
