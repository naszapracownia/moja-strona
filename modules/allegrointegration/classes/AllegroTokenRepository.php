<?php

class AllegroTokenRepository
{
    public function getLatest()
    {
        return Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'allegro_tokens` ORDER BY `id_token` DESC');
    }

    public function save(array $tokenData)
    {
        $existing = $this->getLatest();
        $data = [
            'client_id' => pSQL(Configuration::get(AllegroIntegration::CONFIG_CLIENT_ID)),
            'access_token' => pSQL($tokenData['access_token']),
            'refresh_token' => isset($tokenData['refresh_token']) ? pSQL($tokenData['refresh_token']) : null,
            'expires_at' => isset($tokenData['expires_in']) ? date('Y-m-d H:i:s', time() + (int) $tokenData['expires_in']) : null,
            'scope' => isset($tokenData['scope']) ? pSQL($tokenData['scope']) : null,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if (!$existing) {
            $data['created_at'] = date('Y-m-d H:i:s');
            return Db::getInstance()->insert('allegro_tokens', $data);
        }

        return Db::getInstance()->update('allegro_tokens', $data, 'id_token = ' . (int) $existing['id_token']);
    }
}
