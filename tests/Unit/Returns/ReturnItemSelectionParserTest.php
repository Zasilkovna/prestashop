<?php
/**
 * @author    Packeta s.r.o. <e-commerce.support@packeta.com>
 * @copyright 2015-2026 Packeta s.r.o.
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
declare(strict_types=1);

namespace Packetery\Tests\Unit\Returns;

use Packetery\Returns\ReturnItemOption;
use Packetery\Returns\ReturnItemSelectionParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReturnItemSelectionParserTest extends TestCase
{
    /**
     * @param mixed $postedQuantities
     * @param array<int, int>|null $expectedSelection
     */
    #[DataProvider('parseProvider')]
    public function testParse($postedQuantities, ?array $expectedSelection): void
    {
        $options = [
            new ReturnItemOption(11, 'Mug', 3, 3, 0, 20.0, 1.0),
            new ReturnItemOption(12, 'Plate', 1, 1, 0, 10.0, 1.0),
            new ReturnItemOption(13, 'E-book', 1, 0, 0, 5.0, 0.0),
        ];

        $this->assertSame($expectedSelection, (new ReturnItemSelectionParser())->parse($options, $postedQuantities));
    }

    /**
     * @return array<string, array{mixed, array<int, int>|null}>
     */
    public static function parseProvider(): array
    {
        return [
            'all returnable quantities' => [['11' => '3', '12' => '1'], [11 => 3, 12 => 1]],
            'part of the items and quantities' => [['11' => '2', '12' => '0'], [11 => 2]],
            'nothing selected' => [['11' => '0', '12' => '0'], []],
            'quantity over the returnable amount' => [['11' => '4', '12' => '1'], null],
            'negative quantity' => [['11' => '-1', '12' => '1'], null],
            'non-numeric quantity' => [['11' => 'abc', '12' => '1'], null],
            'decimal quantity' => [['11' => '1.5', '12' => '1'], null],
            'empty quantity' => [['11' => '', '12' => '1'], null],
            'line that cannot be returned' => [['11' => '1', '13' => '1'], null],
            'line not in the order' => [['11' => '1', '99' => '1'], null],
            'nested array as quantity' => [['11' => ['1'], '12' => '1'], null],
            'missing input' => [false, null],
        ];
    }
}
