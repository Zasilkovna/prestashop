{**
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 *
 * Order lines with the quantity to return, shared by the registered (order detail) and guest return forms.
 * Expects items (ReturnItemOption[]).
 *}
<div class="packetery-return-items-wrapper">
<table class="table packetery-return-items" data-empty-selection-message="{l s='Select at least one item to return.' mod='packetery'}">
    <thead>
        <tr>
            <th>{l s='Goods to return' mod='packetery'}</th>
            <th class="packetery-return-items-number">{l s='Ordered' mod='packetery'}</th>
            <th class="packetery-return-items-number">{l s='Quantity to return' mod='packetery'}</th>
        </tr>
    </thead>
    <tbody>
        {foreach $items as $item}
            <tr>
                <td>{$item->getName()|escape:'htmlall':'UTF-8'}</td>
                <td class="packetery-return-items-number">{$item->getOrderedQuantity()|intval}</td>
                <td class="packetery-return-items-number">
                    {if $item->isReturnable()}
                        <span class="packetery-return-stepper">
                            <button type="button" class="btn btn-secondary" data-packetery-step="-1" aria-label="{l s='Decrease quantity' mod='packetery'}">&minus;</button>
                            <input type="number" name="packetery_return_items[{$item->getOrderDetailId()|intval}]" class="form-control packetery-return-item-quantity" min="0" max="{$item->getReturnableQuantity()|intval}" step="1" value="{$item->getReturnableQuantity()|intval}" aria-label="{$item->getName()|escape:'htmlall':'UTF-8'}" required>
                            <button type="button" class="btn btn-secondary" data-packetery-step="1" aria-label="{l s='Increase quantity' mod='packetery'}">+</button>
                        </span>
                    {elseif $item->isAlreadyReturned()}
                        {l s='Already returned.' mod='packetery'}
                    {else}
                        {l s='This item cannot be returned.' mod='packetery'}
                    {/if}
                </td>
            </tr>
        {/foreach}
    </tbody>
</table>
</div>
