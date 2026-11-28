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
 * Adds the back office menu entry for existing installations.
 *
 * @param Muchat $module
 *
 * @return bool
 */
function upgrade_module_1_2_0($module)
{
    return $module->installTab();
}
