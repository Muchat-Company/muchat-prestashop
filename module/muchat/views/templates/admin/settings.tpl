{**
 * Muchat for PrestaShop
 *
 * @author    Muchat
 * @copyright Since 2025 Muchat
 * @license   Proprietary. All rights reserved.
 *}
<link rel="stylesheet" href="{$module_dir|escape:'html':'UTF-8'}views/css/admin.css?v={$muchat_version|escape:'url':'UTF-8'}">
<div class="muchat-admin" id="muchat-admin">
{if !$muchat_connected}
  <div class="panel muchat-welcome">
    <div class="panel-heading"><i class="icon-comments"></i> {l s='Muchat' mod='muchat'}</div>
    <div class="muchat-welcome-body">
      <img class="muchat-logo" src="{$module_dir|escape:'html':'UTF-8'}logo.png" alt="" width="64" height="64">
      <h2>{l s='Connect your store to Muchat' mod='muchat'}</h2>
      <p class="lead">{l s='An AI assistant that answers your customers, finds products and tracks orders, right on your store.' mod='muchat'}</p>
      <ul class="muchat-features list-unstyled">
        <li><i class="icon-comments"></i> <strong>{l s='Chat widget' mod='muchat'}</strong> {l s='Answers customer questions on every page you choose.' mod='muchat'}</li>
        <li><i class="icon-search"></i> <strong>{l s='Product search' mod='muchat'}</strong> {l s='Uses your live prices, options and stock.' mod='muchat'}</li>
        <li><i class="icon-truck"></i> <strong>{l s='Order tracking' mod='muchat'}</strong> {l s='Shows order status after the customer is verified.' mod='muchat'}</li>
      </ul>
      <ol class="muchat-steps">
        <li>{l s='Click Connect to Muchat and sign in, or create a free account.' mod='muchat'}</li>
        <li>{l s='Choose the agent that answers customers in this store.' mod='muchat'}</li>
        <li>{l s='You return here automatically. Products start syncing right away.' mod='muchat'}</li>
      </ol>
    </div>
    <div class="panel-footer">
      <form method="post" action="{$muchat_settings_url|escape:'html':'UTF-8'}">
        <input type="hidden" name="muchat_token" value="{$muchat_token|escape:'html':'UTF-8'}">
        <button type="submit" name="muchat_action" value="connect" class="btn btn-primary btn-lg">
          <i class="icon-link"></i> {l s='Connect to Muchat' mod='muchat'}
        </button>
      </form>
    </div>
  </div>
{else}
  <div class="panel muchat-connection">
    <div class="panel-heading"><i class="icon-link"></i> {l s='Connection' mod='muchat'}</div>
    <div class="row">
      <div class="col-md-8">
        <div class="muchat-identity">
          <img class="muchat-logo" src="{$module_dir|escape:'html':'UTF-8'}logo.png" alt="" width="48" height="48">
          <div>
            <p class="muchat-status"><span class="badge badge-success"><i class="icon-check"></i> {l s='Connected to Muchat' mod='muchat'}</span></p>
            <dl class="muchat-meta">
              {if $muchat_agent_name}<dt>{l s='Agent' mod='muchat'}</dt><dd>{$muchat_agent_name|escape:'html':'UTF-8'}</dd>{/if}
              <dt>{l s='Store' mod='muchat'}</dt><dd><bdi dir="ltr">{$muchat_shop_url|escape:'html':'UTF-8'}</bdi></dd>
            </dl>
          </div>
        </div>
      </div>
      <div class="col-md-4 muchat-actions">
        <a class="btn btn-default" href="{$muchat_dashboard_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer">
          <i class="icon-external-link"></i> {l s='Open Muchat dashboard' mod='muchat'}
        </a>
        <p class="help-block">{l s='Sync progress, product counts and order tracking options are managed in the dashboard.' mod='muchat'}</p>
      </div>
    </div>
    <h4 class="muchat-subheading">{l s='Connection check' mod='muchat'}</h4>
    {if $muchat_health}
      <ul class="list-unstyled muchat-health">
        {foreach from=$muchat_health item=check}
          <li class="{if $check.ok}text-success{else}text-danger{/if}">
            <i class="{if $check.ok}icon-check{else}icon-remove{/if}"></i>
            <span class="muchat-health-label">{$check.label|escape:'html':'UTF-8'}</span>
            <span class="text-muted">{if $check.ok}{l s='Working' mod='muchat'}{else}{$check.hint|escape:'html':'UTF-8'}{/if}</span>
          </li>
        {/foreach}
      </ul>
      <p class="help-block">{l s='Last checked:' mod='muchat'} <bdi>{$muchat_checked_at|escape:'html':'UTF-8'}</bdi></p>
    {else}
      <p class="help-block">{l s='Run a check to confirm the widget, product search and order tracking are working.' mod='muchat'}</p>
    {/if}
    <div class="panel-footer">
      <form method="post" action="{$muchat_settings_url|escape:'html':'UTF-8'}" class="muchat-inline">
        <input type="hidden" name="muchat_token" value="{$muchat_token|escape:'html':'UTF-8'}">
        <button type="submit" name="muchat_action" value="disconnect" class="btn btn-default muchat-danger"
          data-muchat-confirm="{l s='Disconnect this store from Muchat? The widget turns off, and product sync and order tracking stop until you connect again.' mod='muchat'}">
          <i class="icon-unlink"></i> {l s='Disconnect' mod='muchat'}
        </button>
      </form>
      <form method="post" action="{$muchat_settings_url|escape:'html':'UTF-8'}" class="muchat-inline pull-right">
        <input type="hidden" name="muchat_token" value="{$muchat_token|escape:'html':'UTF-8'}">
        <button type="submit" name="muchat_action" value="health" class="btn btn-default">
          <i class="process-icon-refresh"></i> {l s='Check connection' mod='muchat'}
        </button>
      </form>
    </div>
  </div>

  <form method="post" action="{$muchat_settings_url|escape:'html':'UTF-8'}" class="form-horizontal">
    <input type="hidden" name="muchat_token" value="{$muchat_token|escape:'html':'UTF-8'}">
    <div class="panel" id="muchat-widget">
      <div class="panel-heading"><i class="icon-comments"></i> {l s='Chat widget' mod='muchat'}</div>
      <div class="form-group">
        <label class="control-label col-lg-3">{l s='Show the chat widget' mod='muchat'}</label>
        <div class="col-lg-9">
          <span class="switch prestashop-switch fixed-width-lg">
            <input type="radio" name="enabled" id="muchat_enabled_on" value="1"{if $muchat_enabled} checked{/if}>
            <label for="muchat_enabled_on">{l s='Yes' mod='muchat'}</label>
            <input type="radio" name="enabled" id="muchat_enabled_off" value="0"{if !$muchat_enabled} checked{/if}>
            <label for="muchat_enabled_off">{l s='No' mod='muchat'}</label>
            <a class="slide-button btn"></a>
          </span>
          <p class="help-block">{l s='Turn the widget off to hide it from the store without disconnecting.' mod='muchat'}</p>
        </div>
      </div>
      <div class="form-group">
        <label class="control-label col-lg-3">{l s='Signed-in customers only' mod='muchat'}</label>
        <div class="col-lg-9">
          <span class="switch prestashop-switch fixed-width-lg">
            <input type="radio" name="widget_audience" id="muchat_members_on" value="members"{if $muchat_audience == 'members'} checked{/if}>
            <label for="muchat_members_on">{l s='Yes' mod='muchat'}</label>
            <input type="radio" name="widget_audience" id="muchat_members_off" value="all"{if $muchat_audience != 'members'} checked{/if}>
            <label for="muchat_members_off">{l s='No' mod='muchat'}</label>
            <a class="slide-button btn"></a>
          </span>
          <p class="help-block">{l s='When enabled, only customers signed in to their store account see the widget.' mod='muchat'}</p>
        </div>
      </div>
      <div class="form-group">
        <label class="control-label col-lg-3" for="muchat-mode">{l s='Where to show it' mod='muchat'}</label>
        <div class="col-lg-9">
          <select id="muchat-mode" name="widget_mode" class="fixed-width-xxl">
            <option value="except"{if $muchat_mode == 'except'} selected{/if}>{l s='Show everywhere except' mod='muchat'}</option>
            <option value="only"{if $muchat_mode == 'only'} selected{/if}>{l s='Show only on' mod='muchat'}</option>
          </select>
        </div>
      </div>
      <div class="form-group">
        <label class="control-label col-lg-3" for="muchat-paths">{l s='Page paths' mod='muchat'}</label>
        <div class="col-lg-9">
          <textarea id="muchat-paths" name="widget_paths" rows="6" dir="ltr" spellcheck="false" class="muchat-code" aria-describedby="muchat-path-hint" placeholder="/cart&#10;/help/*&#10;&lt;front&gt;">{$muchat_path_text|escape:'html':'UTF-8'}</textarea>
          <div id="muchat-path-hint" class="help-block" aria-live="polite">
            <span data-mode="except"{if $muchat_mode == 'only'} hidden{/if}>{l s='One path per line. Leave empty to show everywhere.' mod='muchat'}</span>
            <span data-mode="only"{if $muchat_mode != 'only'} hidden{/if}>{l s='One path per line. Leave empty to show nowhere.' mod='muchat'}</span>
          </div>
          <details class="muchat-guide">
            <summary>{l s='Path examples and rules' mod='muchat'}</summary>
            <p>{l s='Copy the part of the address after the shop root, starting with /. Keep the language prefix if present. Stop before ? or #.' mod='muchat'}</p>
            <table class="table muchat-examples">
              <tbody>
                <tr><td><code dir="ltr">&lt;front&gt;</code></td><td>{l s='The shop root (/). For a language home such as /fa/, enter /fa on its own line.' mod='muchat'}</td></tr>
                <tr><td><code dir="ltr">/cart</code></td><td>{l s='An exact path. If your cart address ends in /cart?action=show, enter /cart.' mod='muchat'}</td></tr>
                <tr><td><code dir="ltr">{l s='/help/*' mod='muchat'}</code></td><td>{l s='Matches all paths below this directory. To include the directory itself, add its path on a separate line.' mod='muchat'}</td></tr>
              </tbody>
            </table>
            <p>{l s='If your shop is at /store/, use /fa/cart for /store/fa/cart. Persian letters can be entered as they appear in the address.' mod='muchat'}</p>
            <p>{l s='Pages that differ only after ? share a path. Use friendly URLs to give those pages separate rules.' mod='muchat'}</p>
            <p>{l s='Use up to 100 lines, 200 characters per pattern and two * wildcards per line. Uppercase and lowercase letters are distinct.' mod='muchat'}</p>
          </details>
        </div>
      </div>
      {if $muchat_legacy_pages}
        <div class="alert alert-warning">{l s='This version uses paths. Replace any page types selected in the previous version with their paths and save.' mod='muchat'}</div>
      {/if}
      <div class="alert alert-info">{l s='If you use a full-page cache or CDN, purge cached shop pages after saving.' mod='muchat'}</div>
      <div class="panel-footer">
        <button type="submit" name="muchat_action" value="widget" class="btn btn-default pull-right">
          <i class="process-icon-save"></i> {l s='Save' mod='muchat'}
        </button>
      </div>
    </div>
  </form>

  <form method="post" action="{$muchat_settings_url|escape:'html':'UTF-8'}" class="form-horizontal">
    <input type="hidden" name="muchat_token" value="{$muchat_token|escape:'html':'UTF-8'}">
    <div class="panel" id="muchat-customers">
      <div class="panel-heading"><i class="icon-user"></i> {l s='Customers and orders' mod='muchat'}</div>
      <div class="form-group">
        <label class="control-label col-lg-3">{l s='Recognize signed-in customers' mod='muchat'}</label>
        <div class="col-lg-9">
          <span class="switch prestashop-switch fixed-width-lg">
            <input type="radio" name="identify" id="muchat_identify_on" value="1"{if $muchat_identify} checked{/if}>
            <label for="muchat_identify_on">{l s='Yes' mod='muchat'}</label>
            <input type="radio" name="identify" id="muchat_identify_off" value="0"{if !$muchat_identify} checked{/if}>
            <label for="muchat_identify_off">{l s='No' mod='muchat'}</label>
            <a class="slide-button btn"></a>
          </span>
          <p class="help-block">{l s='Muchat receives the signed-in customer’s ID and name, plus email and mobile number when available. Customers can then ask about their own orders without entering contact details.' mod='muchat'}</p>
        </div>
      </div>
      <div class="form-group">
        <label class="control-label col-lg-3" for="muchat-phone">{l s='Customer mobile number' mod='muchat'}</label>
        <div class="col-lg-9">
          <select id="muchat-phone" name="phone_source">
            <option value="">{l s='Automatic (default)' mod='muchat'}</option>
            {foreach from=$muchat_phone_sources key=key item=label}
              <option value="{$key|escape:'html':'UTF-8'}"{if $key == $muchat_phone_source} selected{/if}>{$label|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
          <p class="help-block">{l s='Where to read the customer’s mobile number. Automatic uses Prestayar SmartLogin when it is installed, then the latest billing address. Numbers confirmed by SMS are marked as verified; billing numbers are not.' mod='muchat'}</p>
        </div>
      </div>
      <div class="form-group">
        <label class="control-label col-lg-3">{l s='Extra tracking fields' mod='muchat'}</label>
        <div class="col-lg-9">
          {if $muchat_order_fields}
            <table class="table muchat-fields">
              <thead>
                <tr>
                  <th class="fixed-width-xs"><span class="sr-only">{l s='Share' mod='muchat'}</span></th>
                  <th>{l s='Field' mod='muchat'}</th>
                  <th>{l s='Description for the assistant' mod='muchat'}</th>
                </tr>
              </thead>
              <tbody>
                {foreach from=$muchat_order_fields key=key item=label name=fields}
                  <tr>
                    <td><input type="checkbox" id="muchat-field-{$smarty.foreach.fields.index|intval}" name="order_fields[]" value="{$key|escape:'html':'UTF-8'}"{if isset($muchat_selected_fields[$key])} checked{/if}></td>
                    <td><label for="muchat-field-{$smarty.foreach.fields.index|intval}"><code dir="ltr">{$key|escape:'html':'UTF-8'}</code></label></td>
                    <td><input type="text" aria-label="{l s='Description for the assistant' mod='muchat'}" name="field_labels[{$key|escape:'html':'UTF-8'}]" maxlength="200" value="{if isset($muchat_selected_fields[$key])}{$muchat_selected_fields[$key]|escape:'html':'UTF-8'}{else}{$label|escape:'html':'UTF-8'}{/if}"></td>
                  </tr>
                {/foreach}
              </tbody>
            </table>
            <p class="help-block">{l s='Selected fields are shown to customers only after their order is verified. Up to 30 fields.' mod='muchat'}</p>
          {else}
            <p class="form-control-static text-muted">{l s='Carrier tracking numbers and links are shared automatically. Compatible shipping modules can offer more fields here.' mod='muchat'}</p>
          {/if}
        </div>
      </div>
      <div class="panel-footer">
        <button type="submit" name="muchat_action" value="customer_data" class="btn btn-default pull-right">
          <i class="process-icon-save"></i> {l s='Save' mod='muchat'}
        </button>
      </div>
    </div>
  </form>
{/if}
</div>
<script src="{$module_dir|escape:'html':'UTF-8'}views/js/settings.js?v={$muchat_version|escape:'url':'UTF-8'}" defer></script>
