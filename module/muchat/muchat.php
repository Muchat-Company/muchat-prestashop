<?php
/**
 * Muchat for PrestaShop
 *
 * @author    Muchat
 * @copyright Since 2025 Muchat
 * @license   Proprietary. All rights reserved.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}
require_once __DIR__.'/classes/Store.php';
require_once __DIR__.'/classes/Catalog.php';
require_once __DIR__.'/classes/CustomerData.php';
require_once __DIR__.'/classes/Orders.php';
require_once __DIR__.'/classes/WidgetVisibility.php';

class Muchat extends Module
{
    private $storefrontWidget;

    public function __construct()
    {
        $this->name = 'muchat';
        $this->tab = 'front_office_features';
        $this->version = '1.2.0';
        $this->author = 'Muchat';
        $this->bootstrap = true;
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '8.2.0', 'max' => '9.2.99'];
        parent::__construct();
        $this->displayName = 'Muchat';
        $this->description = $this->l('AI chat that answers customers, finds products and tracks orders on your store.');
        $this->confirmUninstall = $this->l('Uninstalling disconnects this store from Muchat and removes its settings. Continue?');
    }

    public function install()
    {
        if (version_compare(_PS_VERSION_, '9.0.0', '>=') && version_compare(_PS_VERSION_, '9.2.0', '<')) {
            $this->_errors[] = $this->l('Muchat supports PrestaShop 8.2 and 9.2 or later. Update PrestaShop and install the module again.');

            return false;
        }
        return parent::install() && MuchatStore::install() && $this->registerCatalogHooks() && $this->installTab();
    }

    /**
     * Adds a Muchat entry to the back office menu that opens the settings page.
     *
     * @return bool
     */
    public function installTab()
    {
        if (Tab::getIdFromClassName('AdminMuchat')) {
            return true;
        }
        $tab = new Tab();
        $tab->class_name = 'AdminMuchat';
        $tab->module = $this->name;
        $tab->id_parent = (int) Tab::getIdFromClassName('SELL');
        $tab->icon = 'forum';
        $tab->active = true;
        $tab->name = [];
        foreach (Language::getLanguages(false) as $language) {
            $tab->name[(int) $language['id_lang']] = 'fa' === $language['iso_code'] ? 'موچت' : 'Muchat';
        }

        return (bool) $tab->add();
    }

    public function registerCatalogHooks()
    {
        $hooks = ['displayHeader', 'actionFrontControllerSetMedia', 'actionProductSave', 'actionProductUpdate', 'actionProductDelete', 'actionUpdateQuantity'];
        foreach (['Combination', 'SpecificPrice', 'SpecificPriceRule', 'Category', 'Manufacturer', 'Group', 'Tax', 'TaxRule', 'TaxRulesGroup', 'Currency', 'Configuration', 'Image', 'Feature', 'FeatureValue', 'ProductAttribute', 'AttributeGroup'] as $type) {
            foreach (['AddAfter', 'UpdateAfter', 'DeleteAfter'] as $event) {
                $hooks[] = 'actionObject'.$type.$event;
            }
        }

        return $this->registerHook($hooks);
    }

    public function uninstall()
    {
        // Like Disconnect, tell Muchat first so it stops syncing a shop that no longer answers.
        foreach (Db::getInstance()->executeS('SELECT settings FROM `'._DB_PREFIX_.'muchat_shop`', true, false) ?: [] as $row) {
            $settings = json_decode($row['settings'], true);
            if (!empty($settings['connection_id']) && !empty($settings['identity'])) {
                try {
                    MuchatStore::remote('revoke', ['connection' => $settings['connection_id'], 'key' => MuchatStore::open($settings['identity'])]);
                } catch (Throwable $e) {
                    PrestaShopLogger::addLog('Muchat could not revoke a connection during uninstall. Disconnect it from the Muchat dashboard.', 2);
                }
            }
        }
        if (!parent::uninstall()) {
            return false;
        }
        $tabId = (int) Tab::getIdFromClassName('AdminMuchat');
        if ($tabId && !(new Tab($tabId))->delete()) {
            return false;
        }
        foreach (['stock', 'queue', 'shop'] as $name) {
            if (!Db::getInstance()->execute('DROP TABLE IF EXISTS `'._DB_PREFIX_.'muchat_'.$name.'`')) {
                return false;
            }
        }

        return true;
    }

    public function __call($hook, $args)
    {
        if (0 === stripos($hook, 'hookActionObject')) {
            $this->capture(function () use ($args) {
                $obj = $args[0]['object'];
                if (!empty($obj->id_product)) {
                    MuchatStore::markChanged((int) $obj->id_product);
                } elseif (!($obj instanceof Configuration) || 0 === strpos((string) $obj->name, 'PS_')) {
                    MuchatStore::invalidate();
                }
            });
        }
    }

    private function capture($callback)
    {
        try {
            $callback();
        } catch (Throwable $error) {
            PrestaShopLogger::addLog('Muchat catalog event was missed. Scheduled reconciliation will retry.', 2);
        }
    }

    public function hookActionProductSave($params)
    {
        $this->capture(function () use ($params) {
            MuchatStore::markChanged((int) $params['id_product']);
        });
    }

    public function hookActionProductUpdate($params)
    {
        $this->hookActionProductSave($params);
    }

    public function hookActionProductDelete($params)
    {
        $this->hookActionProductSave($params);
    }

    public function hookActionUpdateQuantity($params)
    {
        $this->capture(function () use ($params) {
            MuchatStore::markChanged((int) $params['id_product'], (int) ($params['id_product_attribute'] ?? 0), (int) ($params['id_shop'] ?? 0));
        });
    }

    private function storefrontWidget()
    {
        if (null !== $this->storefrontWidget) {
            return $this->storefrontWidget;
        }
        $this->storefrontWidget = [];
        $row = MuchatStore::row($this->context->shop->id);
        $settings = json_decode($row['settings'] ?? '{}', true);
        if (empty($settings['widget_enabled']) || empty($settings['website_token'])) {
            return [];
        }
        $rules = $settings['widget_visibility'] ?? MuchatWidgetVisibility::DEFAULTS;
        if (!is_array($rules) || !in_array($rules['audience'] ?? null, ['all', 'members'], true)
            || !MuchatWidgetVisibility::matchesPage($rules, $_SERVER['REQUEST_URI'] ?? '/', $this->context->shop->getBaseURI())) {
            return [];
        }

        $membersOnly = 'members' === $rules['audience'];
        if ($membersOnly) {
            // The same storefront URL now returns different HTML before and after login.
            if (!headers_sent()) {
                header('Cache-Control: private, no-store');
                header('Vary: Cookie', false);
            }
            if (!$this->context->customer->isLogged()) {
                return [];
            }
        }
        $this->storefrontWidget = [
            'websiteToken' => $settings['website_token'], 'baseUrl' => getenv('MUCHAT_WIDGET_BASE') ?: 'https://widget.mu.chat',
            'identity' => $this->context->link->getModuleLink('muchat', 'identity'), 'membersOnly' => $membersOnly,
            'logoutUrl' => $this->context->link->getPageLink('index', null, null, 'mylogout'),
        ];

        return $this->storefrontWidget;
    }

    public function hookActionFrontControllerSetMedia()
    {
        if ($this->storefrontWidget()) {
            $this->context->controller->registerJavascript('module-muchat-loader', 'modules/muchat/views/js/widget.js', [
                // A deferred asset keeps its release URL even with PrestaShop JS combining enabled.
                'position' => 'bottom', 'priority' => 200, 'attributes' => 'defer', 'version' => $this->version,
            ]);
        }
    }

    public function hookDisplayHeader()
    {
        $config = $this->storefrontWidget();
        if (!$config) {
            return '';
        }
        $this->context->smarty->assign('muchat_widget_config', json_encode($config));

        return $this->display(__FILE__, 'views/templates/hook/widget-config.tpl');
    }

    public function getContent()
    {
        if (Shop::CONTEXT_SHOP !== Shop::getContext() || !$this->getPermission('configure')) {
            return $this->displayWarning($this->l('Select a shop where you can configure modules.'));
        }
        $shop = (int) $this->context->shop->id;
        $row = MuchatStore::ensure($shop);
        $s = json_decode($row['settings'], true);
        $notices = [
            'connected' => $this->l('Your store is connected to Muchat.'),
            'saved' => $this->l('Settings saved.'),
            'checked' => $this->l('Connection checked.'),
            'disconnected' => $this->l('Your store was disconnected from Muchat.'),
        ];
        $notice = (string) Tools::getValue('muchat_notice');
        $message = isset($notices[$notice]) ? $this->displayConfirmation($notices[$notice]) : '';
        $draftPaths = null;
        $draftMode = null;
        $draftAudience = null;
        $draftEnabled = null;
        $csrf = (string) $this->context->cookie->muchat_form_token;
        if ('' === $csrf) {
            $csrf = bin2hex(random_bytes(32));
            $this->context->cookie->muchat_form_token = $csrf;
            $this->context->cookie->write();
        }
        $action = (string) Tools::getValue('muchat_action');
        if ('POST' === $_SERVER['REQUEST_METHOD'] && '' !== $action) {
            if (!hash_equals($csrf, (string) Tools::getValue('muchat_token'))) {
                return $this->displayError($this->l('Reload this page and try again.'));
            }
            try {
                if ('connect' === $action) {
                    $state = bin2hex(random_bytes(24));
                    $verifier = bin2hex(random_bytes(32));
                    $pending = ['state' => $state, 'verifier' => $verifier, 'expires' => time() + 600];
                    $browser = bin2hex(random_bytes(32));
                    setcookie('muchat_connect', $browser, time() + 600, '/', '', Tools::usingSecureMode(), true);
                    $pending['browser'] = hash('sha256', $browser);
                    $pending['return'] = $this->settingsUrl('connected');
                    foreach (['catalog', 'orders', 'identity'] as $scope) {
                        $pending[$scope] = bin2hex(random_bytes(32));
                    }
                    // Muchat accepts only the public HTTPS address, even when the back office runs on HTTP.
                    $base = (Configuration::get('PS_SSL_ENABLED', null, null, $shop) ? 'https://'.$this->context->shop->domain_ssl
                        : 'http://'.$this->context->shop->domain).$this->context->shop->getBaseURI();
                    MuchatStore::save($shop, 'pending', ['sealed' => MuchatStore::seal(json_encode($pending))]);
                    $result = MuchatStore::remote('connect/sessions', [
                        'state' => $state, 'site_id' => $row['site_id'], 'shop_id' => $shop,
                        'base' => $base, 'challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
                    ]);
                    Tools::redirect(self::dashboardBase().'/integrations/prestashop/'.rawurlencode($result['session_id']).'/connect?state='.rawurlencode($state));
                } elseif ('widget' === $action) {
                    $changes = ['widget_enabled' => !empty($_POST['enabled'])];
                    // An open settings tab from a previous release can still submit its old form.
                    if (isset($_POST['widget_mode']) || isset($_POST['widget_audience'])) {
                        $changes['widget_visibility'] = MuchatWidgetVisibility::fromForm(
                            $_POST['widget_audience'] ?? null, $_POST['widget_mode'] ?? null,
                            $_POST['widget_paths'] ?? ''
                        );
                    }
                    MuchatStore::mergeSettings($shop, $changes, true);
                    Tools::redirectAdmin($this->settingsUrl('saved'));
                } elseif ('customer_data' === $action) {
                    $source = Tools::getValue('phone_source', '');
                    $selected = Tools::getValue('order_fields', []);
                    $labels = Tools::getValue('field_labels', []);
                    $available = MuchatCustomerData::orderFields($shop);
                    if (!is_string($source) || ($source !== '' && !isset(MuchatCustomerData::phoneSources()[$source]))
                        || !is_array($selected) || !is_array($labels) || count($selected) > 30) {
                        throw new InvalidArgumentException();
                    }
                    $fields = [];
                    foreach ($selected as $key) {
                        if (!is_string($key) || !isset($available[$key]) || !is_string($labels[$key] ?? null)) {
                            throw new InvalidArgumentException();
                        }
                        $label = trim(strip_tags($labels[$key]));
                        $fields[$key] = '' === $label ? $available[$key] : Tools::substr($label, 0, 200);
                    }
                    // One switch, like WordPress: recognizing a customer also shares their contact details.
                    MuchatStore::mergeSettings($shop, ['identity_enabled' => !empty($_POST['identify']),
                        'share_profile' => !empty($_POST['identify']), 'phone_source' => $source, 'order_fields' => $fields], true);
                    Tools::redirectAdmin($this->settingsUrl('saved'));
                } elseif ('health' === $action) {
                    $health = MuchatStore::remote('health', ['connection' => $s['connection_id'], 'key' => MuchatStore::open($s['identity'])]);
                    MuchatStore::mergeSettings($shop, ['health' => $health] + self::agentSettings($health), true);
                    Tools::redirectAdmin($this->settingsUrl('checked'));
                } elseif ('disconnect' === $action && !empty($s['connection_id'])) {
                    try {
                        MuchatStore::remote('revoke', ['connection' => $s['connection_id'], 'key' => MuchatStore::open($s['identity'])]);
                    } catch (RuntimeException $e) {
                        if (403 !== $e->getCode()) {
                            throw $e;
                        }
                    }
                    MuchatStore::save($shop, 'settings', []);
                    MuchatStore::save($shop, 'pending', []);
                    Tools::redirectAdmin($this->settingsUrl('disconnected'));
                }
            } catch (InvalidArgumentException $e) {
                $message = $this->displayError('customer_data' === $action
                    ? $this->l('Check the selected phone and order fields and try again.')
                    : ($e->getCode()
                    ? sprintf($this->l('Check line %s of the path patterns against the guide. Your previous settings are still active.'), 'fa' === $this->context->language->iso_code
                        ? strtr((string) $e->getCode(), ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹'])
                        : (string) $e->getCode())
                    : $this->l('Check the visibility options and path patterns. Your previous settings are still active.')));
                if ('widget' === $action) {
                    $draftPaths = is_string($_POST['widget_paths'] ?? null) ? $_POST['widget_paths'] : '';
                    $draftMode = $_POST['widget_mode'] ?? null;
                    $draftAudience = $_POST['widget_audience'] ?? null;
                    $draftEnabled = !empty($_POST['enabled']);
                }
            } catch (Throwable $e) {
                $message = $this->displayError(429 === $e->getCode()
                    ? $this->l('Too many checks in a short time. Wait a minute and try again.')
                    : $this->l('Could not contact Muchat. Check the connection and try again.'));
            }
        }
        $connected = !empty($s['connection_id']);
        $rules = $s['widget_visibility'] ?? MuchatWidgetVisibility::DEFAULTS;
        $this->context->smarty->assign([
            'muchat_connected' => $connected,
            'muchat_version' => $this->version,
            'muchat_settings_url' => $this->settingsUrl(),
            'muchat_shop_url' => $this->context->shop->getBaseURL(true),
            'muchat_agent_name' => (string) ($s['agent_name'] ?? ''),
            'muchat_dashboard_url' => self::dashboardBase().(empty($s['agent_id']) ? '/' : '/agents/'.rawurlencode($s['agent_id']).'/deploy/prestashop'),
            'muchat_health' => $connected ? $this->healthChecks($s['health'] ?? []) : [],
            'muchat_checked_at' => empty($s['health']['checked_at']) ? '' : date($this->context->language->date_format_full, (int) strtotime($s['health']['checked_at'])),
            'muchat_enabled' => $draftEnabled ?? !empty($s['widget_enabled']),
            'muchat_mode' => $draftMode ?? $rules['mode'],
            'muchat_audience' => $draftAudience ?? $rules['audience'],
            'muchat_path_text' => $draftPaths ?? implode("\n", $rules['paths']),
            'muchat_legacy_pages' => !empty($rules['pages']),
            'muchat_identify' => $s['identity_enabled'] ?? true,
            'muchat_phone_sources' => $connected ? MuchatCustomerData::phoneSources() : [],
            'muchat_phone_source' => $s['phone_source'] ?? '',
            'muchat_order_fields' => $connected ? MuchatCustomerData::orderFields($shop) : [],
            'muchat_selected_fields' => $s['order_fields'] ?? [],
            'muchat_token' => $csrf,
        ]);

        // Shops can disable Smarty recompilation. Keep the settings view tied to this release.
        $compileId = $this->getDefaultCompileId().'|muchat_admin_'.$this->version;

        return $message.$this->display(__FILE__, 'views/templates/admin/settings.tpl', null, $compileId);
    }

    /**
     * @param string $notice
     *
     * @return string
     */
    private function settingsUrl($notice = '')
    {
        $params = ['configure' => $this->name];
        if ('' !== $notice) {
            $params['muchat_notice'] = $notice;
        }

        return $this->context->link->getAdminLink('AdminModules', true, [], $params);
    }

    /**
     * @return string
     */
    public static function dashboardBase()
    {
        return rtrim(getenv('MUCHAT_DASHBOARD_BASE') ?: 'https://app.mu.chat', '/');
    }

    /**
     * Agent details returned by Muchat, kept for the settings page.
     *
     * @return array<string, string>
     */
    public static function agentSettings(array $result)
    {
        $agent = $result['agent'] ?? null;
        if (!is_array($agent) || !is_string($agent['id'] ?? null) || '' === $agent['id']) {
            return [];
        }

        return ['agent_id' => $agent['id'], 'agent_name' => Tools::substr(trim((string) ($agent['name'] ?? '')), 0, 200)];
    }

    /**
     * @return array<int, array{label: string, ok: bool, hint: string}>
     */
    private function healthChecks(array $health)
    {
        if (empty($health['checked_at'])) {
            return [];
        }
        $checks = [
            'widget' => [$this->l('Chat widget'), $this->l('Turn on the widget below, or check the website widget of the agent in Muchat.')],
            'catalog' => [$this->l('Product search'), $this->l('Muchat could not read the catalog. Make sure the store is reachable over HTTPS.')],
            'orders' => [$this->l('Order tracking'), $this->l('Turn on the order tracking action for this agent in Muchat.')],
            'identity' => [$this->l('Signed-in customer recognition'), $this->l('Turn on Recognize signed-in customers below.')],
        ];
        $result = [];
        foreach ($checks as $key => list($label, $hint)) {
            $result[] = ['label' => $label, 'ok' => !empty($health[$key]), 'hint' => $hint];
        }

        return $result;
    }
}
