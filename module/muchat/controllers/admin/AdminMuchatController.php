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

/**
 * Back office menu entry. The settings live on the module's configuration page.
 */
class AdminMuchatController extends ModuleAdminController
{
    public function init()
    {
        Tools::redirectAdmin($this->context->link->getAdminLink('AdminModules', true, [], ['configure' => 'muchat']));
    }
}
