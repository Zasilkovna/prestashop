<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
declare(strict_types=1);

namespace Packetery\Tests\Unit\Order;

use Packetery\Order\ClaimEligibility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ClaimEligibilityTest extends TestCase
{
    #[DataProvider('cancelClaimProvider')]
    public function testCancelClaimAvailability(?string $existingClaimId, bool $expected): void
    {
        $eligibility = new ClaimEligibility();

        $this->assertSame($expected, $eligibility->canCancelClaim($existingClaimId));
    }

    /**
     * @return array<string, array{?string, bool}>
     */
    public static function cancelClaimProvider(): array
    {
        return [
            'cancel offered: a claim exists' => ['Z999', true],
            'cancel hidden: no claim (null)' => [null, false],
            'cancel hidden: no claim (empty string)' => ['', false],
        ];
    }
}
