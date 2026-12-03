<?php

namespace Opportify\Laravel\FraudProtection;

use Opportify\Laravel\Exceptions\ApiException;
use Opportify\Laravel\Support\FactorDescriber;

/**
 * A Fraud Protection result.
 *
 * `score`, `level` and `factors` are what the package uses to decide. The
 * whole decoded response, including the per-source breakdown, is in `raw`.
 */
final class AnalysisResult
{
    /**
     * @param  int  $score  Composite risk score, 200 (lowest risk) to 1000 (highest risk).
     * @param  RiskLevel  $level  Risk level derived from the score.
     * @param  list<string>  $factors  Top risk factor codes, such as `email:disposable-domain`.
     * @param  array<mixed>  $raw  The decoded response body.
     */
    public function __construct(
        public readonly int $score,
        public readonly RiskLevel $level,
        public readonly array $factors = [],
        public readonly array $raw = [],
    ) {
    }

    /**
     * @param  array<mixed>  $data  Decoded JSON response body.
     *
     * @throws ApiException when the body is missing `score` or `level`.
     */
    public static function fromArray(array $data): self
    {
        $score = $data['score'] ?? null;
        $level = RiskLevel::fromApi($data['level'] ?? null);

        if (! is_numeric($score) || $level === null) {
            throw ApiException::invalidResponse();
        }

        $factors = [];
        foreach ((array) ($data['factors'] ?? []) as $factor) {
            // Factor codes look like `email:disposable-domain`; keep only those characters.
            $factor = is_string($factor) ? (string) preg_replace('/[^A-Za-z0-9_:.\-]/', '', $factor) : '';
            if ($factor !== '') {
                $factors[] = substr($factor, 0, 100);
            }
        }

        return new self((int) $score, $level, $factors, $data);
    }

    /**
     * Plain-language descriptions of {@see $factors}, in the same order.
     *
     * @return list<string>
     */
    public function describeFactors(): array
    {
        return FactorDescriber::describeAll($this->factors);
    }
}
