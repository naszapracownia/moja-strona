<?php
/**
 * Allegro Integration module for PrestaShop.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class AllegroIntegration extends Module
{
    public const CONFIG_PREFIX = 'ALLEGRO_INTEGRATION_';
    public const CONFIG_CLIENT_ID = self::CONFIG_PREFIX . 'CLIENT_ID';
    public const CONFIG_CLIENT_SECRET = self::CONFIG_PREFIX . 'CLIENT_SECRET';
    public const CONFIG_REDIRECT_URI = self::CONFIG_PREFIX . 'REDIRECT_URI';
    public const CONFIG_ENVIRONMENT = self::CONFIG_PREFIX . 'ENVIRONMENT';
    public const CONFIG_ORDER_STATUS_MAPPING = self::CONFIG_PREFIX . 'ORDER_STATUS_MAPPING';
    public const CONFIG_SYNC_SCHEDULE = self::CONFIG_PREFIX . 'SYNC_SCHEDULE';
    public const CONFIG_AUTO_REFRESH = self::CONFIG_PREFIX . 'AUTO_REFRESH';

    /** @var array<string, mixed> */
    protected $configFormValues = [];

    public function __construct()
    {
        $this->name = 'allegrointegration';
        $this->tab = 'administration';
        $this->version = '1.0.0';
        $this->author = 'OpenAI';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Allegro Integration');
        $this->description = $this->l('Integrates Allegro orders with PrestaShop.');
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => _PS_VERSION_];
    }

    public function install()
    {
        if (!parent::install()) {
            return false;
        }

        if (
            !$this->registerHook('displayBackOfficeHeader')
            || !$this->registerHook('actionCronJob')
            || !$this->registerHook('actionValidateOrder')
            || !$this->registerHook('displayAdminOrder')
        ) {
            return false;
        }

        return $this->installDatabase() && $this->registerTab();
    }

    public function uninstall()
    {
        Configuration::deleteByName(self::CONFIG_CLIENT_ID);
        Configuration::deleteByName(self::CONFIG_CLIENT_SECRET);
        Configuration::deleteByName(self::CONFIG_REDIRECT_URI);
        Configuration::deleteByName(self::CONFIG_ENVIRONMENT);
        Configuration::deleteByName(self::CONFIG_ORDER_STATUS_MAPPING);
        Configuration::deleteByName(self::CONFIG_SYNC_SCHEDULE);
        Configuration::deleteByName(self::CONFIG_AUTO_REFRESH);

        $this->unregisterTab();
        $this->uninstallDatabase();

        return parent::uninstall();
    }

    protected function installDatabase()
    {
        $sql = [];

        $sql[] = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'allegro_tokens` (
            `id_token` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `client_id` VARCHAR(128) NOT NULL,
            `access_token` TEXT NOT NULL,
            `refresh_token` TEXT,
            `expires_at` DATETIME NULL,
            `scope` TEXT,
            `created_at` DATETIME NOT NULL,
            `updated_at` DATETIME NULL
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4';

        $sql[] = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'allegro_logs` (
            `id_log` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `log_type` VARCHAR(64) NOT NULL,
            `message` TEXT,
            `context` TEXT,
            `created_at` DATETIME NOT NULL
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4';

        $sql[] = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'allegro_status_mapping` (
            `id_mapping` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `allegro_status` VARCHAR(64) NOT NULL,
            `ps_status` INT UNSIGNED NOT NULL,
            `date_add` DATETIME NOT NULL,
            UNIQUE KEY `unique_status` (`allegro_status`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4';

        $sql[] = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'allegro_orders` (
            `id_allegro_order` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `allegro_id` VARCHAR(64) NOT NULL,
            `id_order` INT UNSIGNED NOT NULL,
            `date_add` DATETIME NOT NULL,
            UNIQUE KEY `allegro_unique` (`allegro_id`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4';

        foreach ($sql as $query) {
            if (!Db::getInstance()->execute($query)) {
                return false;
            }
        }

        return true;
    }

    protected function uninstallDatabase()
    {
        $sql = [];
        $sql[] = 'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'allegro_tokens`';
        $sql[] = 'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'allegro_logs`';
        $sql[] = 'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'allegro_status_mapping`';
        $sql[] = 'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'allegro_orders`';

        foreach ($sql as $query) {
            Db::getInstance()->execute($query);
        }

        return true;
    }

    protected function registerTab()
    {
        $tabId = (int) Tab::getIdFromClassName('AdminAllegroIntegration');
        if ($tabId) {
            return true;
        }

        $tab = new Tab();
        $tab->active = 1;
        $tab->class_name = 'AdminAllegroIntegration';
        $tab->name = [];
        foreach (Language::getLanguages(false) as $lang) {
            $tab->name[(int) $lang['id_lang']] = $this->l('Allegro Integration');
        }
        $tab->id_parent = (int) Tab::getIdFromClassName('IMPROVE');
        $tab->module = $this->name;

        return (bool) $tab->add();
    }

    protected function unregisterTab()
    {
        $tabId = (int) Tab::getIdFromClassName('AdminAllegroIntegration');
        if ($tabId) {
            $tab = new Tab($tabId);
            $tab->delete();
        }
    }

    public function getContent()
    {
        $output = '';

        if (Tools::isSubmit('submitAllegroIntegration') || Tools::isSubmit('submitOrderStatusMapping')) {
            $this->postProcess();
            $output .= $this->displayConfirmation($this->l('Settings updated'));
        }

        $this->context->smarty->assign([
            'module_dir' => $this->_path,
            'authorize_url' => $this->getAuthorizationUrl(),
            'token' => $this->getStoredToken(),
            'logs' => $this->getRecentLogs(),
            'next_schedule' => Configuration::get(self::CONFIG_SYNC_SCHEDULE),
            'order_states' => OrderState::getOrderStates($this->context->language->id),
            'status_mapping' => $this->getStatusMapping(),
        ]);

        return $output . $this->renderForm() . $this->renderLogs();
    }

    protected function postProcess()
    {
        $formValues = $this->getConfigFormValues();
        foreach (array_keys($formValues) as $key) {
            $value = Tools::getValue($key, $formValues[$key]);
            Configuration::updateValue($key, $value);
        }

        if (Tools::isSubmit('submitOrderStatusMapping')) {
            $mapping = Tools::getValue('status_mapping');
            if (is_array($mapping)) {
                $this->updateStatusMapping($mapping);
            }
        }
    }

    protected function updateStatusMapping(array $mapping)
    {
        Db::getInstance()->execute('TRUNCATE TABLE `' . _DB_PREFIX_ . 'allegro_status_mapping`');
        foreach ($mapping as $allegroStatus => $psStatus) {
            $psStatusId = (int) $psStatus;
            if ($psStatusId <= 0) {
                continue;
            }

            $insert = [
                'allegro_status' => pSQL($allegroStatus),
                'ps_status' => $psStatusId,
                'date_add' => date('Y-m-d H:i:s'),
            ];

            Db::getInstance()->insert('allegro_status_mapping', $insert);
        }
    }

    protected function renderForm()
    {
        $defaultLang = (int) Configuration::get('PS_LANG_DEFAULT');

        $fieldsForm = [
            'form' => [
                'legend' => [
                    'title' => $this->l('General settings'),
                    'icon' => 'icon-cogs',
                ],
                'input' => [
                    [
                        'type' => 'select',
                        'label' => $this->l('Environment'),
                        'name' => self::CONFIG_ENVIRONMENT,
                        'options' => [
                            'query' => [
                                ['id' => 'sandbox', 'name' => $this->l('Sandbox')],
                                ['id' => 'production', 'name' => $this->l('Production')],
                            ],
                            'id' => 'id',
                            'name' => 'name',
                        ],
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Client ID'),
                        'name' => self::CONFIG_CLIENT_ID,
                        'required' => true,
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Client secret'),
                        'name' => self::CONFIG_CLIENT_SECRET,
                        'required' => true,
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Redirect URI'),
                        'name' => self::CONFIG_REDIRECT_URI,
                        'desc' => $this->l('URL used for Allegro OAuth callback'),
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Automatically refresh tokens'),
                        'name' => self::CONFIG_AUTO_REFRESH,
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'auto_refresh_on', 'value' => 1, 'label' => $this->l('Enabled')],
                            ['id' => 'auto_refresh_off', 'value' => 0, 'label' => $this->l('Disabled')],
                        ],
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Cron schedule (CRON expression)'),
                        'name' => self::CONFIG_SYNC_SCHEDULE,
                        'desc' => $this->l('Defines how often orders and tokens are synchronized.'),
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                ],
            ],
        ];

        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->module = $this;
        $helper->table = $this->table;
        $helper->default_form_language = $defaultLang;
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG', 0);

        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitAllegroIntegration';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false)
            . '&configure=' . $this->name . '&tab_module=' . $this->tab . '&module_name=' . $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->tpl_vars = [
            'fields_value' => $this->getConfigFormValues(),
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => $this->context->language->id,
        ];

        return $helper->generateForm([$fieldsForm]);
    }

    protected function renderLogs()
    {
        return $this->display(__FILE__, 'views/templates/admin/configure.tpl');
    }

    protected function getConfigFormValues()
    {
        if (!$this->configFormValues) {
            $this->configFormValues = [
                self::CONFIG_ENVIRONMENT => Configuration::get(self::CONFIG_ENVIRONMENT, null, null, null, 'sandbox'),
                self::CONFIG_CLIENT_ID => Configuration::get(self::CONFIG_CLIENT_ID),
                self::CONFIG_CLIENT_SECRET => Configuration::get(self::CONFIG_CLIENT_SECRET),
                self::CONFIG_REDIRECT_URI => Configuration::get(self::CONFIG_REDIRECT_URI, null, null, null, $this->getDefaultRedirectUri()),
                self::CONFIG_SYNC_SCHEDULE => Configuration::get(self::CONFIG_SYNC_SCHEDULE, null, null, null, '*/15 * * * *'),
                self::CONFIG_AUTO_REFRESH => (int) Configuration::get(self::CONFIG_AUTO_REFRESH, null, null, null, 1),
            ];
        }

        return $this->configFormValues;
    }

    protected function getAuthorizationUrl()
    {
        $clientId = Configuration::get(self::CONFIG_CLIENT_ID);
        $redirectUri = Configuration::get(self::CONFIG_REDIRECT_URI, null, null, null, $this->getDefaultRedirectUri());
        $env = Configuration::get(self::CONFIG_ENVIRONMENT, null, null, null, 'sandbox');

        if (!$clientId) {
            return '';
        }

        $baseUrl = $env === 'production' ? 'https://allegro.pl/auth/oauth/authorize' : 'https://allegro.pl.allegrosandbox.pl/auth/oauth/authorize';
        $state = Tools::encrypt($this->context->employee->id . '|' . time());

        $params = http_build_query([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'scope' => 'allegro:api:orders:read allegro:api:payments:read',
        ]);

        return $baseUrl . '?' . $params;
    }

    protected function getDefaultRedirectUri()
    {
        return $this->context->link->getModuleLink($this->name, 'oauthcallback');
    }

    protected function getStoredToken()
    {
        $row = Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'allegro_tokens` ORDER BY `id_token` DESC');
        return $row ?: [];
    }

    protected function getRecentLogs()
    {
        return Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'allegro_logs` ORDER BY `created_at` DESC LIMIT 50'
        ) ?: [];
    }

    protected function getStatusMapping()
    {
        $rows = Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'allegro_status_mapping`');
        $mapping = [];
        foreach ($rows as $row) {
            $mapping[$row['allegro_status']] = (int) $row['ps_status'];
        }

        return $mapping;
    }

    public function hookDisplayBackOfficeHeader()
    {
        $this->context->controller->addCSS($this->_path . 'views/css/admin.css');
    }

    public function hookActionCronJob()
    {
        if (!Configuration::get(self::CONFIG_AUTO_REFRESH)) {
            return;
        }

        require_once __DIR__ . '/classes/AllegroTokenRefresher.php';
        require_once __DIR__ . '/classes/AllegroOrderSynchronizer.php';

        $refresher = new AllegroTokenRefresher($this);
        $refresher->refreshToken();

        $synchronizer = new AllegroOrderSynchronizer($this);
        $synchronizer->synchronize();
    }

    public function hookActionValidateOrder($params)
    {
        // Placeholder for additional logic when orders are validated.
    }

    public function hookDisplayAdminOrder($params)
    {
        // Placeholder for order detail enhancements.
    }

    public function log($type, $message, array $context = [])
    {
        Db::getInstance()->insert('allegro_logs', [
            'log_type' => pSQL($type),
            'message' => pSQL($message, true),
            'context' => pSQL(json_encode($context), true),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
