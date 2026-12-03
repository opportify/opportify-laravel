<?php

namespace Opportify\Laravel\Tests\Unit;

use Opportify\Laravel\FraudProtection\AnalysisResult;
use Opportify\Laravel\FraudProtection\Guidance;
use Opportify\Laravel\FraudProtection\RiskLevel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GuidanceTest extends TestCase
{
    /**
     * @param  array<mixed>  $sources
     */
    private static function analysis(string $level, array $sources): AnalysisResult
    {
        return AnalysisResult::fromArray(['score' => 900, 'level' => $level, 'factors' => [], 'sources' => $sources]);
    }

    /** Every email problem at once: the decision order picks the first. */
    private const ALL_EMAIL = [
        'emailCorrection' => 'jane@gmail.com',
        'isFormatValid' => false,
        'emailType' => 'disposable',
        'isDeliverable' => 'no',
        'addressSignals' => ['isNoReply' => true, 'isRoleAddress' => true],
    ];

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function emailOrder(): iterable
    {
        $email = self::ALL_EMAIL;
        yield 'correction first' => [$email, Guidance::EMAIL_CORRECTION];
        $email['emailCorrection'] = '';
        yield 'then invalid format' => [$email, Guidance::EMAIL_INVALID];
        $email['isFormatValid'] = true;
        yield 'then disposable' => [$email, Guidance::EMAIL_DISPOSABLE];
        $email['emailType'] = 'free';
        yield 'then no-reply' => [$email, Guidance::EMAIL_NOREPLY];
        $email['addressSignals']['isNoReply'] = false;
        yield 'then undeliverable' => [$email, Guidance::EMAIL_UNDELIVERABLE];
        $email['isDeliverable'] = 'unknown';
        yield 'then role address' => [$email, Guidance::EMAIL_ROLE];
    }

    /**
     * @param  array<mixed>  $email
     */
    #[DataProvider('emailOrder')]
    public function test_email_messages_follow_the_decision_order(array $email, string $expected): void
    {
        $this->assertSame($expected, Guidance::forBlocked(self::analysis('highest', ['email' => $email, 'ip' => ['connectionType' => 'tor']]))[0]);
    }

    public function test_correction_carries_the_suggestion(): void
    {
        $this->assertSame([Guidance::EMAIL_CORRECTION, ['suggestion' => 'jane@gmail.com']], Guidance::emailSituation(['emailCorrection' => ' jane@gmail.com ']));
    }

    public function test_is_deliverable_is_compared_as_a_string(): void
    {
        $this->assertNull(Guidance::emailSituation(['isDeliverable' => false]));
        $this->assertSame(Guidance::EMAIL_UNDELIVERABLE, Guidance::emailSituation(['isDeliverable' => 'NO'])[0] ?? null);
    }

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function networkCases(): iterable
    {
        yield 'tor' => [['connectionType' => 'tor', 'blocklisted' => ['isBlockListed' => true]], Guidance::NETWORK_HIGH_RISK];
        yield 'open proxy' => [['connectionType' => 'open-proxy'], Guidance::NETWORK_HIGH_RISK];
        yield 'blocklisted before cloud' => [['connectionType' => 'cloud-provider', 'blocklisted' => ['isBlockListed' => true]], Guidance::NETWORK_BLOCKLISTED];
        yield 'cloud provider' => [['connectionType' => 'cloud-provider'], Guidance::NETWORK_UNVERIFIED];
        yield 'vpn' => [['connectionType' => 'VPN'], Guidance::NETWORK_UNVERIFIED];
        yield 'residential' => [['connectionType' => 'residential', 'blocklisted' => ['isBlockListed' => false]], Guidance::GENERIC];
        yield 'null blocklisted' => [['connectionType' => null, 'blocklisted' => null], Guidance::GENERIC];
    }

    /**
     * @param  array<mixed>  $ip
     */
    #[DataProvider('networkCases')]
    public function test_network_messages_when_the_level_is_high_or_highest(array $ip, string $expected): void
    {
        $this->assertSame($expected, Guidance::forBlocked(self::analysis('high', ['email' => ['isDeliverable' => 'yes'], 'ip' => $ip]))[0]);
        $this->assertSame($expected, Guidance::forBlocked(self::analysis('highest', ['ip' => $ip]))[0]);
    }

    public function test_network_messages_are_ignored_below_high(): void
    {
        $this->assertSame(Guidance::GENERIC, Guidance::forBlocked(self::analysis('medium', ['ip' => ['connectionType' => 'tor']]))[0]);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function missingSources(): iterable
    {
        yield 'no sources' => [null];
        yield 'sources not an array' => ['n/a'];
        yield 'null email and ip' => [['email' => null, 'ip' => null]];
        yield 'empty email and ip' => [['email' => [], 'ip' => []]];
        yield 'scalar signals' => [['email' => ['addressSignals' => 'x', 'emailCorrection' => 5], 'ip' => ['blocklisted' => 'x']]];
    }

    #[DataProvider('missingSources')]
    public function test_missing_or_null_sources_fall_back_to_generic(mixed $sources): void
    {
        $result = AnalysisResult::fromArray(['score' => 990, 'level' => 'highest', 'sources' => $sources]);

        $this->assertSame([Guidance::GENERIC, []], Guidance::forBlocked($result));
        $this->assertNull(Guidance::forGuidance($result, true));
    }

    public function test_guidance_covers_fixable_problems_and_role_only_when_asked(): void
    {
        $role = self::analysis('low', ['email' => ['addressSignals' => ['isRoleAddress' => true]]]);
        $this->assertNull(Guidance::forGuidance($role, false));
        $this->assertSame(Guidance::EMAIL_ROLE, Guidance::forGuidance($role, true)[0] ?? null);

        $network = self::analysis('low', ['ip' => ['connectionType' => 'tor']]);
        $this->assertNull(Guidance::forGuidance($network, true), 'Network problems never produce guidance.');

        $this->assertSame(Guidance::EMAIL_NOREPLY, Guidance::forGuidance(self::analysis('low', ['email' => ['addressSignals' => ['isNoReply' => true]]]), false)[0] ?? null);
    }

    public function test_keys_and_email_detection(): void
    {
        $this->assertCount(10, Guidance::KEYS);
        $this->assertTrue(Guidance::isEmailKey(Guidance::EMAIL_ROLE));
        $this->assertFalse(Guidance::isEmailKey(Guidance::NETWORK_UNVERIFIED));
        $this->assertFalse(Guidance::isEmailKey(Guidance::GENERIC));
        $this->assertSame(RiskLevel::High, self::analysis('high', [])->level);
    }
}
