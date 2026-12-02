<?php

namespace Opportify\Laravel\Tests\Feature;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Opportify\Laravel\FraudProtection\FraudProtectionClient;
use Opportify\Laravel\FraudProtection\RiskLevel;
use Opportify\Laravel\Insights\EmailInsights;
use Opportify\Laravel\Rules\OpportifyEmail;
use Opportify\Laravel\Rules\OpportifyFraud;
use Opportify\Laravel\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class RulesTest extends TestCase
{
    /**
     * Binds an Email Insights client whose SDK calls are answered by $responses.
     *
     * @param  list<Response|\Throwable>  $responses
     */
    private function fakeEmailInsights(array $responses): void
    {
        $mock = new MockHandler($responses);
        $this->laravel()->instance(EmailInsights::class, new EmailInsights(
            $this->laravel()->make('config'),
            $this->laravel()->make('cache'),
            static fn (array $options): GuzzleClient => new GuzzleClient($options + ['handler' => HandlerStack::create($mock)]),
        ));
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private static function emailResponse(array $body): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($body + ['emailAddress' => 'jane@example.com']));
    }

    public function test_fraud_rule_passes_in_monitor_mode(): void
    {
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(990, 'highest'))]);

        $validator = Validator::make(['email' => 'jane@example.com'], ['email' => [new OpportifyFraud()]]);

        $this->assertTrue($validator->passes());
    }

    public function test_fraud_rule_fails_in_block_mode_with_the_blocked_message(): void
    {
        config(['opportify.fraud.mode' => 'block', 'opportify.fraud.blocked_message' => 'Not this time.']);
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(990, 'highest'))]);

        $validator = Validator::make(
            ['contact' => ['email' => 'jane@example.com'], 'first_name' => 'Jane'],
            ['contact.email' => [new OpportifyFraud('leadCapture')]],
        );

        $this->assertSame(['contact.email' => ['Not this time.']], $validator->errors()->toArray());
        Http::assertSent(fn (ClientRequest $sent): bool => $sent['email'] === 'jane@example.com'
            && $sent['firstName'] === 'Jane'
            && $sent['submissionType'] === 'leadCapture');
    }

    public function test_string_rule_with_parameters(): void
    {
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(990, 'highest'))]);

        $validator = Validator::make(['email' => 'jane@example.com'], ['email' => 'opportify_fraud:contactForm,block']);

        $this->assertSame(['email' => ["We couldn't verify some of the details you entered. Please check them and try again."]], $validator->errors()->toArray());
        Http::assertSent(fn (ClientRequest $sent): bool => $sent['submissionType'] === 'contactForm');

        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(990, 'highest'))]);
        request()->attributes->remove(\Opportify\Laravel\FraudProtection\FraudProtection::REQUEST_ATTRIBUTE);
        $this->assertTrue(Validator::make(['email' => 'joe@example.com'], ['email' => 'opportify_fraud'])->passes());
    }

    public function test_string_rule_keeps_a_custom_message(): void
    {
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(990, 'highest'))]);

        $validator = Validator::make(['email' => 'jane@example.com'], ['email' => 'opportify_fraud:registration,block'], ['email.opportify_fraud' => 'Custom.']);

        $this->assertSame(['email' => ['Custom.']], $validator->errors()->toArray());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string|null}>
     */
    public static function emailResults(): iterable
    {
        yield 'deliverable' => [['isDeliverable' => 'yes', 'emailType' => 'free'], null];
        yield 'unknown deliverability' => [['isDeliverable' => 'unknown'], null];
        yield 'correction' => [['emailCorrection' => 'jane@gmail.com', 'isDeliverable' => 'no'], 'Did you mean jane@gmail.com? Please confirm your email address.'];
        yield 'invalid' => [['isFormatValid' => false], 'The email address provided does not look valid. Please review it.'];
        yield 'disposable' => [['isDeliverable' => 'no', 'emailType' => 'disposable'], 'Temporary or disposable email addresses are not accepted. Please use a permanent email address.'];
        yield 'no-reply' => [['addressSignals' => ['isNoReply' => true]], 'This address cannot receive replies. Please use an email address you can check.'];
        yield 'undeliverable' => [['isDeliverable' => 'no', 'emailType' => 'free'], 'We could not confirm this email address with the provider. Could you double-check it?'];
        yield 'role is off by default' => [['addressSignals' => ['isRoleAddress' => true]], null];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('emailResults')]
    public function test_email_rule_defaults(array $body, ?string $message): void
    {
        $this->fakeEmailInsights([self::emailResponse($body)]);

        $validator = Validator::make(['email' => 'jane@example.com'], ['email' => [new OpportifyEmail()]]);

        $this->assertSame($message === null ? [] : ['email' => [$message]], $validator->errors()->toArray());
    }

    public function test_email_rule_options_and_risk_level(): void
    {
        $config = $this->laravel()->make('config');
        $result = ['isDeliverable' => 'no', 'emailType' => 'disposable', 'riskReport' => ['score' => 800, 'level' => 'high']];

        $off = ['email_disposable' => false, 'email_undeliverable' => false];

        $this->assertSame(['email_disposable', []], (new OpportifyEmail())->situation($result, $config));
        $this->assertNull((new OpportifyEmail($off))->situation($result, $config));
        $this->assertSame(['generic', []], (new OpportifyEmail($off, RiskLevel::High))->situation($result, $config));
        $this->assertSame(['generic', []], (new OpportifyEmail($off, 'medium'))->situation($result, $config));
        $this->assertNull((new OpportifyEmail($off, 'highest'))->situation($result, $config));
        $this->assertSame(['email_role', []], (new OpportifyEmail(['email_role' => true]))->situation(['addressSignals' => ['isRoleAddress' => true]], $config));

        config(['opportify.email.risk_level' => 'high', 'opportify.email.reject' => $off]);
        $this->assertSame(['generic', []], (new OpportifyEmail())->situation($result, $config));
        $this->assertNull((new OpportifyEmail())->situation(['riskReport' => 'n/a'], $config));
    }

    public function test_email_string_rule_with_configured_message(): void
    {
        config(['opportify.messages.email_undeliverable' => 'Use an address that receives {suggestion}mail.']);
        $this->fakeEmailInsights([self::emailResponse(['isDeliverable' => 'no'])]);

        $validator = Validator::make(['email' => 'jane@example.com'], ['email' => 'opportify_email']);

        $this->assertSame(['email' => ['Use an address that receives {suggestion}mail.']], $validator->errors()->toArray());
    }

    public function test_fraud_rule_guides_email_only_for_posted_forms(): void
    {
        config(['opportify.fraud.guide_email' => true]);
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(300, 'low') + [
            'sources' => ['email' => ['isDeliverable' => 'no']],
        ])]);

        // A console import (the synthetic GET request) gets no email guidance.
        $this->assertTrue(Validator::make(['email' => 'jane@example.com'], ['email' => [new OpportifyFraud()]])->passes());

        $this->laravel()->instance('request', \Illuminate\Http\Request::create('/register', 'POST', ['email' => 'joe@example.com']));
        $validator = Validator::make(['email' => 'joe@example.com'], ['email' => 'opportify_fraud']);
        $this->assertSame(['email' => ['We could not confirm this email address with the provider. Could you double-check it?']], $validator->errors()->toArray());
    }

    public function test_translations_can_be_overridden(): void
    {
        config(['opportify.fraud.mode' => 'block']);
        $this->laravel()->make('translator')->addLines(['opportify.generic' => 'Mensagem genérica.'], 'pt', 'opportify');
        $this->laravel()->setLocale('pt');
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(990, 'highest'))]);

        $this->assertSame(['email' => ['Mensagem genérica.']], Validator::make(['email' => 'jane@example.com'], ['email' => [new OpportifyFraud()]])->errors()->toArray());
    }

    public function test_email_rule_fails_open_and_logs_on_api_errors(): void
    {
        Log::shouldReceive('channel')->andReturnSelf();
        Log::shouldReceive('warning')->once()->withArgs(fn (string $message): bool => str_contains($message, 'Email Insights API error')
            && str_contains($message, 'The email address was accepted.'));
        $this->fakeEmailInsights([new Response(500, [], '')]);

        $this->assertTrue(Validator::make(['email' => 'jane@example.com'], ['email' => [new OpportifyEmail()]])->passes());
    }

    public function test_email_rule_ignores_empty_and_non_string_values(): void
    {
        $this->fakeEmailInsights([]);

        $this->assertTrue(Validator::make(['email' => ['x']], ['email' => [new OpportifyEmail()]])->passes());
        $this->assertTrue(Validator::make(['email' => ' '], ['email' => [new OpportifyEmail()]])->passes());
    }
}
