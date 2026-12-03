<?php

namespace Opportify\Laravel\Tests\Unit;

use Opportify\Laravel\FraudProtection\AnalysisResult;
use Opportify\Laravel\FraudProtection\Decision;
use Opportify\Laravel\FraudProtection\DecisionPolicy;
use Opportify\Laravel\FraudProtection\Outcome;
use Opportify\Laravel\FraudProtection\RiskLevel;
use Opportify\Laravel\FraudProtection\SubmissionType;
use PHPUnit\Framework\TestCase;

final class DecisionPolicyTest extends TestCase
{
    public function test_monitor_mode_flags_but_never_blocks(): void
    {
        $policy = new DecisionPolicy(false, RiskLevel::High);

        $decision = $policy->decide(new AnalysisResult(980, RiskLevel::Highest));

        $this->assertSame(Outcome::Flagged, $decision->outcome);
        $this->assertFalse($decision->isBlocked());
    }

    public function test_blocking_mode_blocks_at_or_above_threshold(): void
    {
        $policy = new DecisionPolicy(true, RiskLevel::High);

        $this->assertTrue($policy->decide(new AnalysisResult(850, RiskLevel::High))->isBlocked());
        $this->assertTrue($policy->decide(new AnalysisResult(990, RiskLevel::Highest))->isBlocked());
    }

    public function test_results_below_threshold_are_allowed(): void
    {
        $policy = new DecisionPolicy(true, RiskLevel::High);

        $decision = $policy->decide(new AnalysisResult(500, RiskLevel::Medium));

        $this->assertSame(Outcome::Allowed, $decision->outcome);
        $this->assertFalse($decision->isBlocked());
    }

    public function test_skipped_and_error_decisions_never_block(): void
    {
        $this->assertFalse(Decision::skipped('no_api_key')->isBlocked());
        $this->assertFalse(Decision::error('http_500')->isBlocked());
    }

    public function test_summary_contains_no_personal_data(): void
    {
        $decision = new Decision(Outcome::Blocked, new AnalysisResult(910, RiskLevel::Highest, ['email:disposable', 'ip:vpn']));

        $this->assertSame(
            'Fraud Protection: submissionType=registration outcome=blocked level=highest score=910 factors=email:disposable,ip:vpn',
            $decision->summary(SubmissionType::Registration),
        );
        $this->assertSame(
            'Fraud Protection: submissionType=contactForm outcome=error reason=http_429',
            Decision::error('http_429')->summary(SubmissionType::ContactForm),
        );
    }
}
