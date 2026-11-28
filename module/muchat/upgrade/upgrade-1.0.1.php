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

function upgrade_module_1_0_1($module)
{
    if (!$module->registerCatalogHooks()) {
        return false;
    }
    MuchatStore::invalidate();

    return true;
}
