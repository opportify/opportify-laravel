<?php

namespace Opportify\Laravel\FraudProtection;

/**
 * Risk levels returned by the Fraud Protection API, from least to most risky.
 */
enum RiskLevel: string
{
    case Lowest = 'lowest';
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Highest = 'highest';

    /**
     * Parses a level returned by the API. Unknown values return null.
     */
    public static function fromApi(mixed $value): ?self
    {
        if (! is_string($value)) {
            return null;
        }

        return self::tryFrom(strtolower(trim($value)));
    }

    /**
     * Ordinal rank: lowest = 0 … highest = 4.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Lowest => 0,
            self::Low => 1,
            self::Medium => 2,
            self::High => 3,
            self::Highest => 4,
        };
    }

    public function meetsOrExceeds(self $threshold): bool
    {
        return $this->rank() >= $threshold->rank();
    }

    /**
     * Human-readable label for the control panel.
     */
    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * @return array<string, string> value => label, for select inputs
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
