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
class MuchatIdentityModuleFrontController extends ModuleFrontController
{
    public function postProcess()
    {
        header('Content-Type: application/json');
        header('Cache-Control: private, no-store');
        if ('POST' !== $_SERVER['REQUEST_METHOD'] || ($_SERVER['HTTP_X_MUCHAT_WIDGET'] ?? '') !== '1') {
            http_response_code(403);
            exit;
        }
        $row = MuchatStore::row($this->context->shop->id);
        $s = json_decode($row['settings'] ?? '{}', true);
        if (empty($s['widget_enabled']) || !$this->context->customer->isLogged() || $this->context->customer->is_guest) {
            exit('{}');
        }
        $customer = $this->context->customer;
        if (isset($s['identity_enabled']) && !$s['identity_enabled']) {
            // Only the browser needs a local marker to separate two anonymous member sessions.
            exit(json_encode(['member' => true, 'subject' => hash_hmac('sha256', $row['site_id'].':'.$customer->id, _COOKIE_KEY_)]));
        }
        try {
            $payload = ['connection' => $s['connection_id'], 'key' => MuchatStore::open($s['identity']), 'customer_id' => (int) $customer->id];
            // Shops that turned sharing off in 1.1 keep that choice until the merchant saves again.
            if ($s['share_profile'] ?? true) {
                $payload += MuchatCustomerData::profile($customer, (int) $this->context->shop->id, $s['phone_source'] ?? '');
            }
            $result = MuchatStore::remote('identity', $payload);
            exit(json_encode($result));
        } catch (Throwable $e) {
            http_response_code(503);
            exit('{}');
        }
    }
}
