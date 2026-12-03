<?php

namespace Opportify\Laravel\FraudProtection;

/**
 * What the package decided for one submission.
 */
final class Decision
{
    /**
     * @param  string|null  $reason  Short code explaining a skipped or failed check, e.g. `no_api_key` or `http_429`.
     */
    public function __construct(
        public readonly Outcome $outcome,
        public readonly ?AnalysisResult $result = null,
        public readonly ?string $reason = null,
    ) {
    }

    public static function skipped(string $reason): self
    {
        return new self(Outcome::Skipped, null, $reason);
    }

    public static function error(string $reason): self
    {
        return new self(Outcome::Error, null, $reason);
    }

    public function isBlocked(): bool
    {
        return $this->outcome === Outcome::Blocked;
    }

    /**
     * One log line with no personal data: outcome, level, score and factor codes.
     */
    public function summary(SubmissionType $type): string
    {
        $parts = [
            'submissionType='.$type->value,
            'outcome='.$this->outcome->value,
        ];

        if ($this->result !== null) {
            $parts[] = 'level='.$this->result->level->value;
            $parts[] = 'score='.$this->result->score;
            if ($this->result->factors !== []) {
                $parts[] = 'factors='.implode(',', $this->result->factors);
            }
        }

        if ($this->reason !== null) {
            $parts[] = 'reason='.$this->reason;
        }

        return 'Fraud Protection: '.implode(' ', $parts);
    }
}
