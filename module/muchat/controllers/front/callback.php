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
class MuchatCallbackModuleFrontController extends ModuleFrontController
{
    public function postProcess()
    {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        $shop = (int) $this->context->shop->id;
        $row = MuchatStore::row($shop);
        $wrapped = json_decode($row['pending'] ?? '{}', true);
        $p = isset($wrapped['sealed']) ? json_decode(MuchatStore::open($wrapped['sealed']), true) : [];
        if (!$p || $p['expires'] < time() || !hash_equals($p['state'], (string) Tools::getValue('state')) || !hash_equals($p['browser'], hash('sha256', $_COOKIE['muchat_connect'] ?? ''))) {
            http_response_code(403);
            exit;
        }
        try {
            $result = MuchatStore::remote('connect/token', ['code' => Tools::getValue('code'), 'verifier' => $p['verifier'],
                'catalog' => $p['catalog'], 'orders' => $p['orders'], 'identity' => $p['identity']]);
            MuchatStore::mergeSettings($shop, [
                'connection_id' => $result['connection_id'], 'website_token' => $result['website_token'],
                'catalog' => hash('sha256', $p['catalog']), 'orders' => hash('sha256', $p['orders']), 'identity' => MuchatStore::seal($p['identity']),
            ] + Muchat::agentSettings($result));
            MuchatStore::save($shop, 'pending', []);
            try {
                // The merchant lands on a settings page that already shows whether everything works.
                $health = MuchatStore::remote('health', ['connection' => $result['connection_id'], 'key' => $p['identity']]);
                MuchatStore::mergeSettings($shop, ['health' => $health], true);
            } catch (Throwable $e) {
                // A later check from the settings page reports the same status.
            }
            Tools::redirect($p['return']);
        } catch (Throwable $e) {
            http_response_code(503);
            exit($this->module->l('Connection could not be completed. Return to module settings and reconnect.'));
        }
    }
}
