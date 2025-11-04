<?php

class AllegroApiClient
{
    /** @var AllegroIntegration */
    protected $module;

    public function __construct(AllegroIntegration $module)
    {
        $this->module = $module;
    }

    public function getEnvironmentBaseUrl()
    {
        $env = Configuration::get(AllegroIntegration::CONFIG_ENVIRONMENT, null, null, null, 'sandbox');
        if ($env === 'production') {
            return 'https://api.allegro.pl';
        }

        return 'https://api.allegro.pl.allegrosandbox.pl';
    }

    public function getOAuthBaseUrl()
    {
        $env = Configuration::get(AllegroIntegration::CONFIG_ENVIRONMENT, null, null, null, 'sandbox');
        if ($env === 'production') {
            return 'https://allegro.pl/auth/oauth';
        }

        return 'https://allegro.pl.allegrosandbox.pl/auth/oauth';
    }

    public function requestToken($code)
    {
        return $this->callTokenEndpoint([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => Configuration::get(
                AllegroIntegration::CONFIG_REDIRECT_URI,
                null,
                null,
                null,
                $this->module->context->link->getModuleLink($this->module->name, 'oauthcallback')
            ),
        ]);
    }

    public function refreshToken($refreshToken)
    {
        return $this->callTokenEndpoint([
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ]);
    }

    public function getOrders($accessToken, array $query = [])
    {
        $url = $this->getEnvironmentBaseUrl() . '/order/checkout-forms';
        if ($query) {
            $url .= '?' . http_build_query($query);
        }

        $response = $this->request('GET', $url, $accessToken);
        return $response;
    }

    protected function callTokenEndpoint(array $params)
    {
        $url = $this->getOAuthBaseUrl() . '/token';
        $clientId = Configuration::get(AllegroIntegration::CONFIG_CLIENT_ID);
        $clientSecret = Configuration::get(AllegroIntegration::CONFIG_CLIENT_SECRET);

        $headers = [
            'Content-Type: application/x-www-form-urlencoded',
            'Authorization: Basic ' . base64_encode($clientId . ':' . $clientSecret),
        ];

        return $this->rawRequest('POST', $url, http_build_query($params), $headers);
    }

    protected function request($method, $url, $accessToken, $body = null)
    {
        $headers = [
            'Accept: application/vnd.allegro.public.v1+json',
            'Authorization: Bearer ' . $accessToken,
        ];

        if ($body) {
            $headers[] = 'Content-Type: application/json';
        }

        return $this->rawRequest($method, $url, $body, $headers);
    }

    protected function rawRequest($method, $url, $body, array $headers)
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        if ($body) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($response === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('Curl error: ' . $error);
        }
        curl_close($ch);

        $decoded = json_decode($response, true);
        if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException('Invalid JSON response: ' . json_last_error_msg());
        }

        if ($status >= 400) {
            throw new RuntimeException('API error (' . $status . '): ' . $response);
        }

        return $decoded ?: [];
    }
}
