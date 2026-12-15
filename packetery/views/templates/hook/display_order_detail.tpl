{**
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 *}

<section class="box">
    <h3>{l s='Packeta' mod='packetery'}</h3>

    {if $isPacketaOrder}
        <p>{$pickupPointLabel|escape:'htmlall':'UTF-8'}: <strong>{$pickupPointName|escape:'htmlall':'UTF-8'}</strong></p>
    {/if}

    {if $returnFlashCreated}
        <p class="alert alert-success">{l s='Your return has been created.' mod='packetery'}</p>
    {elseif $returnFlashPending}
        <p class="alert alert-success">{l s='Your return request has been submitted and is being processed by the e-shop.' mod='packetery'}</p>
    {elseif $returnFlashExists}
        <p class="alert alert-info">{l s='No new return has been created.' mod='packetery'}</p>
    {elseif $returnFlashConsent}
        <p class="alert alert-danger">{l s='You must agree to the Terms of Service and the Privacy Policy to create a return.' mod='packetery'}</p>
    {elseif $returnFlashItems}
        <p class="alert alert-danger">{l s='Select at least one item to return.' mod='packetery'}</p>
    {elseif $returnFlashLimit}
        <p class="alert alert-danger">{l s='The selected goods exceed the maximum value or weight of a return. Select fewer items.' mod='packetery'}</p>
    {elseif $returnFlashSelection}
        <p class="alert alert-danger">{l s='The selected goods can no longer be returned. Check your selection.' mod='packetery'}</p>
    {elseif $returnFlashStale}
        <p class="alert alert-danger">{l s='The returns of this order have changed in the meantime. Check the form and submit it again.' mod='packetery'}</p>
    {elseif $returnFlashError}
        <p class="alert alert-danger">{l s='The return could not be created. Please check your e-mail and phone number and try again, or contact the e-shop.' mod='packetery'}</p>
    {/if}

    {if $returnState == 'created'}
        <p>{l s='Packeta sends the return details to your e-mail. If the e-mail does not arrive, contact the e-shop.' mod='packetery'}</p>
    {elseif $returnState == 'pending'}
        <p>{l s='Your return request is being processed by the e-shop.' mod='packetery'}</p>
    {elseif $returnState == 'form'}
        <h4>{l s='Return goods' mod='packetery'}</h4>
        <form action="{$returnActionUrl|escape:'htmlall':'UTF-8'}" method="post" class="packetery-return-form" novalidate>
            <input type="hidden" name="id_order" value="{$returnOrderId|intval}">
            <input type="hidden" name="token" value="{$returnToken|escape:'htmlall':'UTF-8'}">
            <input type="hidden" name="packetery_return_state" value="{$returnFormState|escape:'htmlall':'UTF-8'}">
            {include file="module:packetery/views/templates/hook/_returnItemsSelect.tpl" items=$returnItems}
            <h5>{l s='Contact details' mod='packetery'}</h5>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="packetery_return_email" class="packetery-required">{l s='E-mail address' mod='packetery'}</label>
                    <input type="email" id="packetery_return_email" name="packetery_email" class="form-control" value="{$returnPrefillEmail|escape:'htmlall':'UTF-8'}" required>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="packetery_return_phone">{l s='Phone' mod='packetery'}</label>
                    <input type="text" id="packetery_return_phone" name="packetery_phone" class="form-control" value="{$returnPrefillPhone|escape:'htmlall':'UTF-8'}">
                </div>
            </div>
            {include file="module:packetery/views/templates/hook/_returnConsentCheckbox.tpl" consentTermsTag=$consentTermsTag consentPrivacyTag=$consentPrivacyTag}
            <button type="submit" name="submitPacketeryReturn" class="btn btn-primary">
                {l s='Return goods via Packeta' mod='packetery'}
            </button>
        </form>
    {/if}

    {if $returnHistory && $returnHistory|@count > 0}
        {include file="module:packetery/views/templates/hook/_returnHistoryTable.tpl" history=$returnHistory}
    {/if}
</section>
