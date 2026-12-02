<?php

namespace Opportify\Laravel\Tests\Unit;

use Opportify\Laravel\FraudProtection\RiskLevel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RiskLevelTest extends TestCase
{
    public function test_parses_api_values_case_insensitively(): void
    {
        $this->assertSame(RiskLevel::High, RiskLevel::fromApi('high'));
        $this->assertSame(RiskLevel::Highest, RiskLevel::fromApi(' HIGHEST '));
    }

    public function test_unknown_values_are_null(): void
    {
        $this->assertNull(RiskLevel::fromApi('critical'));
        $this->assertNull(RiskLevel::fromApi(null));
        $this->assertNull(RiskLevel::fromApi(800));
    }

    /**
     * @return iterable<string, array{RiskLevel, RiskLevel, bool}>
     */
    public static function thresholds(): iterable
    {
        yield 'below' => [RiskLevel::Medium, RiskLevel::High, false];
        yield 'equal' => [RiskLevel::High, RiskLevel::High, true];
        yield 'above' => [RiskLevel::Highest, RiskLevel::High, true];
        yield 'lowest threshold matches everything' => [RiskLevel::Lowest, RiskLevel::Lowest, true];
        yield 'highest threshold' => [RiskLevel::High, RiskLevel::Highest, false];
    }

    #[DataProvider('thresholds')]
    public function test_meets_or_exceeds(RiskLevel $level, RiskLevel $threshold, bool $expected): void
    {
        $this->assertSame($expected, $level->meetsOrExceeds($threshold));
    }

    public function test_options_are_ordered_from_lowest_to_highest(): void
    {
        $this->assertSame(
            ['lowest' => 'Lowest', 'low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'highest' => 'Highest'],
            RiskLevel::options(),
        );
    }
}
