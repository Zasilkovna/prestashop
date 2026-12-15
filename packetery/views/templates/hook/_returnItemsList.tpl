{**
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 *
 * Goods of one return, shared by the customer return history and the admin order detail.
 * Expects items (ReturnItem[]); a return without items covers the whole order.
 *}
{if $items|@count > 0}
    {foreach $items as $item}
        {$item->getQuantity()|intval}&times; {$item->getName()|escape:'htmlall':'UTF-8'}{if !$item@last}<br>{/if}
    {/foreach}
{else}
    {l s='Whole order' mod='packetery'}
{/if}
