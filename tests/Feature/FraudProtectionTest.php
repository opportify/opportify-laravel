<?php

namespace Opportify\Laravel\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Opportify\Laravel\Events\CheckFailed;
use Opportify\Laravel\Events\CheckingSubmission;
use Opportify\Laravel\Events\SubmissionBlocked;
use Opportify\Laravel\Events\SubmissionChecked;
use Opportify\Laravel\Events\SubmissionFlagged;
use Opportify\Laravel\Facades\Opportify;
use Opportify\Laravel\FraudProtection\CheckRequest;
use Opportify\Laravel\FraudProtection\FraudProtection;
use Opportify\Laravel\FraudProtection\FraudProtectionClient;
use Opportify\Laravel\FraudProtection\Outcome;
use Opportify\Laravel\FraudProtection\RiskLevel;
use Opportify\Laravel\FraudProtection\SubmissionType;
use Opportify\Laravel\Tests\TestCase;

final class FraudProtectionTest extends TestCase
{
    private function fraud(): FraudProtection
    {
        return Opportify::fraud();
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, string>  $headers
     */
    private static function visitorRequest(array $input = [], array $headers = []): Request
    {
        $server = ['REMOTE_ADDR' => '203.0.113.10', 'HTTP_HOST' => 'internal.local'];
        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return Request::create('https://internal.local/register', 'POST', $input, [], [], $server);
    }

    private static function checking(): CheckRequest
    {
        $request = new CheckRequest(SubmissionType::Registration);
        $request->email = 'jane@example.com';

        return $request;
    }

    public function test_create_request_reads_ip_request_context_token_and_origin(): void
    {
        $request = self::visitorRequest(
            ['opportifyToken' => 'opptok_v1.abc', 'opportifyFormUUID' => 'form-1'],
            [
                'User-Agent' => 'Mozilla/5.0 Firefox/140.0',
                'Accept-Language' => 'pt-BR,pt;q=0.9',
                'Referer' => 'https://www.example.com/register?email=jane%40example.com',
                'Origin' => 'https://App.Example.com',
            ],
        );

        $check = $this->fraud()->createRequest($request, 'registration');
        $payload = $check->toPayload();

        $this->assertSame('203.0.113.10', $payload['userIp']);
        $this->assertSame([
            'user_agent' => 'Mozilla/5.0 Firefox/140.0',
            'accept_language' => 'pt-BR,pt;q=0.9',
            'referer' => 'https://www.example.com/register',
        ], $payload['formData']);
        $this->assertSame('opptok_v1.abc', $payload['opportifyToken']);
        $this->assertSame('form-1', $payload['opportifyFormUUID']);
        $this->assertSame('app.example.com', $payload['origin']);
        $this->assertSame('registration', $payload['submissionType']);
    }

    public function test_origin_falls_back_to_app_url_then_request_host(): void
    {
        $input = ['opportifyToken' => 'opptok_v1.abc', 'opportifyFormUUID' => 'form-1'];

        $this->assertSame('www.example.com', $this->fraud()->createRequest(self::visitorRequest($input))->origin);

        config(['app.url' => null]);
        $this->assertSame('internal.local', $this->fraud()->createRequest(self::visitorRequest($input))->origin);
    }

    public function test_token_without_form_uuid_is_not_used(): void
    {
        $check = $this->fraud()->createRequest(self::visitorRequest(['opportifyToken' => 'opptok_v1.abc']));

        $this->assertNull($check->opportifyToken);
        $this->assertNull($check->origin);
    }

    public function test_request_context_can_be_turned_off(): void
    {
        config(['opportify.fraud.request_context' => false]);

        $check = $this->fraud()->createRequest(self::visitorRequest([], ['User-Agent' => 'Mozilla/5.0']));

        $this->assertSame([], $check->requestContext);
    }

    public function test_create_request_from_input_uses_the_field_map(): void
    {
        $request = self::visitorRequest([
            'email' => 'jane@example.com',
            'name' => 'Jane Doe',
            'password' => 'secret-password',
            'company' => ['Example', 'Inc'],
            'phone' => '',
            'mobile' => '+14155551234',
        ]);

        $payload = $this->fraud()->createRequestFromInput($request, SubmissionType::Trial)->toPayload();

        $this->assertSame('jane@example.com', $payload['email']);
        $this->assertSame('Jane Doe', $payload['fullName']);
        $this->assertSame('Example Inc', $payload['companyName']);
        $this->assertSame('+14155551234', $payload['phone1']);
        $this->assertSame('trial', $payload['submissionType']);
        $this->assertNotContains('secret-password', $payload, 'Unmapped fields such as passwords are never sent.');
    }

    public function test_field_map_ignores_unknown_and_reserved_properties(): void
    {
        config(['opportify.fraud.fields' => [
            'email' => 'work_email',
            'origin' => ['site'],
            'unknown' => ['x'],
            0 => ['y'],
        ]]);

        $check = $this->fraud()->createRequestFromInput(self::visitorRequest(), 'leadCapture', ['work_email' => 'jane@example.com', 'site' => 'evil.example']);

        $this->assertSame('jane@example.com', $check->email);
        $this->assertNull($check->origin);
    }

    public function test_unknown_submission_type_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown submission type "signup"');

        FraudProtection::submissionType('signup');
    }

    public function test_submission_type_is_case_insensitive(): void
    {
        $this->assertSame(SubmissionType::ContactForm, FraudProtection::submissionType(' contactform '));
    }

    public function test_monitor_mode_flags_and_dispatches_events(): void
    {
        Event::fake([SubmissionChecked::class, SubmissionFlagged::class, SubmissionBlocked::class, CheckFailed::class]);
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(990, 'highest', ['email:disposable-domain']))]);

        $decision = $this->fraud()->check(self::checking(), 'custom');

        $this->assertSame(Outcome::Flagged, $decision->outcome);
        $this->assertFalse($decision->isBlocked());
        Event::assertDispatched(SubmissionChecked::class, fn (SubmissionChecked $e): bool => $e->decision === $decision && $e->source === 'custom');
        Event::assertDispatched(SubmissionFlagged::class);
        Event::assertNotDispatched(SubmissionBlocked::class);
        Event::assertNotDispatched(CheckFailed::class);
    }

    public function test_block_mode_blocks_at_the_configured_level(): void
    {
        config(['opportify.fraud.mode' => 'block', 'opportify.fraud.risk_level' => 'high']);
        Event::fake([SubmissionBlocked::class, SubmissionFlagged::class]);
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(880, 'high'))]);

        $this->assertTrue($this->fraud()->check(self::checking())->isBlocked());
        Event::assertDispatched(SubmissionBlocked::class);
        Event::assertNotDispatched(SubmissionFlagged::class);
    }

    public function test_block_argument_overrides_the_mode(): void
    {
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(990, 'highest'))]);

        $this->assertTrue($this->fraud()->check(self::checking(), 'custom', true)->isBlocked());
    }

    public function test_results_below_the_level_are_allowed(): void
    {
        Event::fake([SubmissionChecked::class, SubmissionFlagged::class]);
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(300, 'low'))]);

        $this->assertSame(Outcome::Allowed, $this->fraud()->check(self::checking())->outcome);
        Event::assertDispatched(SubmissionChecked::class);
        Event::assertNotDispatched(SubmissionFlagged::class);
    }

    public function test_api_errors_fail_open_and_dispatch_checking_failed(): void
    {
        config(['opportify.fraud.mode' => 'block']);
        Event::fake([CheckFailed::class, SubmissionChecked::class]);
        Http::fake(fn () => throw new ConnectionException('timed out'));

        $decision = $this->fraud()->check(self::checking(), 'rule');

        $this->assertSame(Outcome::Error, $decision->outcome);
        $this->assertSame('transport', $decision->reason);
        $this->assertFalse($decision->isBlocked());
        Event::assertDispatched(CheckFailed::class, fn (CheckFailed $e): bool => $e->exception->reasonCode() === 'transport');
        Event::assertNotDispatched(SubmissionChecked::class);
    }

    public function test_missing_api_key_skips_without_a_call(): void
    {
        config(['opportify.api_key' => '  ']);
        Http::fake();

        $decision = $this->fraud()->check(self::checking());

        $this->assertSame(Outcome::Skipped, $decision->outcome);
        $this->assertSame('no_api_key', $decision->reason);
        $this->assertFalse($this->fraud()->isConfigured());
        Http::assertNothingSent();
    }

    public function test_request_without_email_or_ip_is_skipped(): void
    {
        Http::fake();

        $decision = $this->fraud()->check(new CheckRequest(SubmissionType::ContactForm));

        $this->assertSame('no_email_or_ip', $decision->reason);
        Http::assertNothingSent();
    }

    public function test_listeners_can_change_or_skip_the_request(): void
    {
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody())]);
        Event::listen(CheckingSubmission::class, function (CheckingSubmission $event): void {
            $event->request->requestContext = [];
            $event->request->firstName = null;
        });

        $request = self::checking();
        $request->firstName = 'Jane';
        $request->requestContext = ['user_agent' => 'Mozilla/5.0'];
        $this->fraud()->check($request);

        Http::assertSent(fn (ClientRequest $sent): bool => $sent->data() === ['email' => 'jane@example.com', 'submissionType' => 'registration']);

        Event::listen(CheckingSubmission::class, fn (CheckingSubmission $event) => $event->skip());
        $this->assertSame('event', $this->fraud()->check(self::checking())->reason);
        Http::assertSentCount(1);
    }

    public function test_logs_a_summary_without_personal_data(): void
    {
        config(['opportify.log.channel' => 'stack']);
        Log::shouldReceive('channel')->with('stack')->andReturnSelf();
        Log::shouldReceive('info')->once()->with('Fraud Protection: submissionType=registration outcome=flagged level=highest score=990 factors=ip:vpn source=custom');
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(990, 'highest', ['ip:vpn']))]);

        $this->fraud()->check(self::checking());
    }

    public function test_logs_a_warning_when_the_api_fails(): void
    {
        Log::shouldReceive('channel')->with(null)->andReturnSelf();
        Log::shouldReceive('warning')->once()->withArgs(fn (string $message): bool => str_contains($message, 'HTTP 503')
            && str_contains($message, 'The submission was allowed.')
            && ! str_contains($message, 'jane@example.com'));
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response('', 503)]);

        $this->fraud()->check(self::checking());
    }

    public function test_logging_can_be_turned_off(): void
    {
        config(['opportify.log.enabled' => false]);
        Log::shouldReceive('channel')->never();
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody())]);

        $this->fraud()->check(self::checking());
    }

    public function test_analyze_accepts_an_array_and_throws_on_errors(): void
    {
        Http::fake([FraudProtectionClient::ENDPOINT => Http::sequence()
            ->push(self::fraudBody(500, 'medium'))
            ->push(['errorCode' => 'INVALID_TOKEN'], 403)]);

        $this->assertSame(RiskLevel::Medium, $this->fraud()->analyze(['email' => 'jane@example.com'])->level);

        $this->expectException(\Opportify\Laravel\Exceptions\ApiException::class);
        $this->fraud()->analyze(self::checking());
    }

    public function test_settings_fall_back_to_safe_defaults(): void
    {
        config([
            'opportify.fraud.mode' => 'sometimes',
            'opportify.fraud.risk_level' => 'extreme',
            'opportify.fraud.blocked_message' => '',
            'opportify.fraud.email_field' => null,
            'opportify.timeout' => 'slow',
        ]);

        $this->assertFalse($this->fraud()->blocks());
        $this->assertSame(RiskLevel::Highest, $this->fraud()->riskLevel());
        $this->assertSame("We couldn't verify some of the details you entered. Please check them and try again.", $this->fraud()->blockedMessage());
        $this->assertSame('email', $this->fraud()->errorField());
        $this->assertSame('email', $this->fraud()->formErrorKey());
    }

    public function test_user_agent_names_the_package(): void
    {
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody())]);

        $this->fraud()->check(self::checking());

        Http::assertSent(fn (ClientRequest $sent): bool => str_starts_with($sent->header('User-Agent')[0] ?? '', 'opportify-laravel/'));
    }
}
