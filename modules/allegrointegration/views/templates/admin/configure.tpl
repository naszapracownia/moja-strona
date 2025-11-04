<div class="panel">
  <h3><i class="icon-link"></i> {l s='Allegro connection' mod='allegrointegration'}</h3>
  {if $authorize_url}
    <a class="btn btn-primary" href="{$authorize_url|escape:'htmlall':'UTF-8'}" target="_blank">
      {l s='Authorize Allegro account' mod='allegrointegration'}
    </a>
  {else}
    <div class="alert alert-warning">
      {l s='Provide Client ID before authorizing with Allegro.' mod='allegrointegration'}
    </div>
  {/if}

  {if $token && $token.access_token}
    <div class="alert alert-success" style="margin-top:15px;">
      <p><strong>{l s='Access token stored' mod='allegrointegration'}</strong></p>
      <p>{l s='Expires at:' mod='allegrointegration'} {$token.expires_at|default:'-'}</p>
      <p>{l s='Scope:' mod='allegrointegration'} {$token.scope|default:'-'}</p>
    </div>
  {/if}
</div>

<div class="panel">
  <h3><i class="icon-refresh"></i> {l s='Status mapping' mod='allegrointegration'}</h3>
  <form method="post">
    <input type="hidden" name="submitOrderStatusMapping" value="1">
    <table class="table">
      <thead>
        <tr>
          <th>{l s='Allegro status' mod='allegrointegration'}</th>
          <th>{l s='PrestaShop status' mod='allegrointegration'}</th>
        </tr>
      </thead>
      <tbody>
        {assign var=allegro_statuses value=[
          'READY_FOR_PROCESSING',
          'READY_FOR_SHIPMENT',
          'SENT',
          'DELIVERED',
          'CANCELLED'
        ]}
        {foreach from=$allegro_statuses item=allegro_status}
          <tr>
            <td><strong>{$allegro_status}</strong></td>
            <td>
              <select name="status_mapping[{$allegro_status}]" class="fixed-width-lg">
                <option value="0">{l s='-- Select --' mod='allegrointegration'}</option>
                {foreach from=$order_states item=state}
                  <option value="{$state.id_order_state}" {if isset($status_mapping[$allegro_status]) && $status_mapping[$allegro_status] == $state.id_order_state}selected{/if}>
                    {$state.name|escape:'htmlall':'UTF-8'}
                  </option>
                {/foreach}
              </select>
            </td>
          </tr>
        {/foreach}
      </tbody>
    </table>
    <div class="panel-footer">
      <button type="submit" class="btn btn-primary">
        <i class="icon-save"></i> {l s='Save mapping' mod='allegrointegration'}
      </button>
    </div>
  </form>
</div>

<div class="panel">
  <h3><i class="icon-calendar"></i> {l s='Synchronization schedule' mod='allegrointegration'}</h3>
  <p>{l s='Current CRON expression:' mod='allegrointegration'} <code>{$next_schedule|escape:'htmlall':'UTF-8'}</code></p>
  <p>{l s='Register the actionCronJob hook in the PrestaShop Cronjobs module with the desired frequency.' mod='allegrointegration'}</p>
</div>

<div class="panel">
  <h3><i class="icon-list"></i> {l s='Synchronization logs' mod='allegrointegration'}</h3>
  <div id="allegrointegration-logs">
    {if $logs}
      <ul class="list-unstyled">
        {foreach from=$logs item=log}
          <li>
            <strong>[{$log.created_at}] {$log.log_type|escape:'htmlall':'UTF-8'}</strong>
            <div>{$log.message|escape:'htmlall':'UTF-8'}</div>
          </li>
        {/foreach}
      </ul>
    {else}
      <p>{l s='No log entries yet.' mod='allegrointegration'}</p>
    {/if}
  </div>
</div>
