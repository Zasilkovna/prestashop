<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
declare(strict_types=1);

namespace Packetery\Order;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Pure claim-availability logic (no PrestaShop objects),
 * used by both the grid icon and the server-side check. Creating a return goes through ReturnCreationGate.
 */
class ClaimEligibility
{
    public function canCancelClaim(?string $existingClaimId): bool
    {
        return $existingClaimId !== null && $existingClaimId !== '';
    }
}
