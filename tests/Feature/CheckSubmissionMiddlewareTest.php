<?php

namespace Opportify\Laravel\Tests\Feature;

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Opportify\Laravel\FraudProtection\Decision;
use Opportify\Laravel\FraudProtection\FraudProtection;
use Opportify\Laravel\FraudProtection\FraudProtectionClient;
use Opportify\Laravel\Rules\OpportifyFraud;
use Opportify\Laravel\Tests\TestCase;

final class CheckSubmissionMiddlewareTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $handler = function (Request $request) {
            $decision = $request->attributes->get(FraudProtection::REQUEST_ATTRIBUTE);

            return response()->json(['outcome' => $decision instanceof Decision ? $decision->outcome->value : null]);
        };

        $router->match(['GET', 'POST'], '/register', $handler)->middleware('opportify.check');
        $router->post('/contact', $handler)->middleware('opportify.check:contactForm,block');
        $router->post('/monitored', $handler)->middleware('opportify.check:contactForm,monitor');
        $router->post('/bad-mode', $handler)->middleware('opportify.check:contactForm,sometimes');
        $router->post('/with-rule', function (Request $request) {
            $request->validate(['email' => ['required', new OpportifyFraud()]]);

            return response()->json(['ok' => true]);
        })->middleware('opportify.check');
    }

    public function test_monitor_mode_lets_risky_submissions_through(): void
    {
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(990, 'highest'))]);

        $this->post('/register', ['email' => 'jane@example.com', 'name' => 'Jane Doe', 'password' => 'secret'])
            ->assertOk()
            ->assertJson(['outcome' => 'flagged']);

        Http::assertSent(fn (ClientRequest $sent): bool => $sent['email'] === 'jane@example.com'
            && $sent['fullName'] === 'Jane Doe'
            && $sent['submissionType'] === 'registration'
            && $sent['userIp'] === '127.0.0.1'
            && ! in_array('secret', $sent->data(), true));
    }

    public function test_block_mode_returns_a_validation_error(): void
    {
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(990, 'highest'))]);

        $this->postJson('/contact', ['email' => 'jane@example.com', 'message' => 'Hello'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => "We couldn't verify some of the details you entered."]);

        $this->from('/contact-form')->post('/contact', ['email' => 'jane@example.com'])
            ->assertRedirect('/contact-form')
            ->assertSessionHasErrors('email');
    }

    public function test_block_mode_uses_the_configured_form_key_and_message(): void
    {
        config(['opportify.fraud.form_error_key' => 'form', 'opportify.fraud.blocked_message' => 'Please contact support.']);
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(990, 'highest'))]);

        $this->postJson('/contact', ['email' => 'jane@example.com'])
            ->assertJsonValidationErrors(['form' => 'Please contact support.'])
            ->assertJsonMissingValidationErrors('email');
    }

    public function test_blocked_email_problem_goes_on_the_email_field(): void
    {
        config(['opportify.fraud.form_error_key' => 'form', 'opportify.fraud.email_field' => 'work_email']);
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(990, 'highest') + [
            'sources' => ['email' => ['emailType' => 'disposable'], 'ip' => ['connectionType' => 'tor']],
        ])]);

        $this->postJson('/contact', ['email' => 'jane@example.com'])
            ->assertJsonValidationErrors(['work_email' => 'Temporary or disposable email addresses are not accepted.'])
            ->assertJsonMissingValidationErrors('form');
    }

    public function test_blocked_network_problem_is_form_level(): void
    {
        config(['opportify.fraud.form_error_key' => 'form']);
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(990, 'highest') + [
            'sources' => ['email' => ['isDeliverable' => 'yes'], 'ip' => ['connectionType' => 'tor']],
        ])]);

        $this->postJson('/contact', ['email' => 'jane@example.com'])
            ->assertJsonValidationErrors(['form' => 'The connection you are using was flagged as high risk.']);
    }

    public function test_guide_email_shows_fixable_problems_below_the_level_in_monitor_mode(): void
    {
        config(['opportify.fraud.guide_email' => true]);
        Http::fake([FraudProtectionClient::ENDPOINT => Http::sequence()
            ->push(self::fraudBody(400, 'low') + ['sources' => ['email' => ['emailCorrection' => 'jane@gmail.com']]])
            ->push(self::fraudBody(400, 'low') + ['sources' => ['email' => ['addressSignals' => ['isRoleAddress' => true]]]])]);

        $this->postJson('/register', ['email' => 'jane@gmial.com'])
            ->assertJsonValidationErrors(['email' => 'Did you mean jane@gmail.com? Please confirm your email address.']);

        // Role addresses need their own setting.
        $this->postJson('/register', ['email' => 'info@example.com'])->assertOk();
    }

    public function test_guide_email_is_off_by_default(): void
    {
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(400, 'low') + ['sources' => ['email' => ['isFormatValid' => false]]])]);

        $this->postJson('/register', ['email' => 'jane@example'])->assertOk();
    }

    public function test_block_mode_allows_lower_levels(): void
    {
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(700, 'high'))]);

        $this->postJson('/contact', ['email' => 'jane@example.com'])->assertOk()->assertJson(['outcome' => 'allowed']);
    }

    public function test_monitor_parameter_overrides_block_setting(): void
    {
        config(['opportify.fraud.mode' => 'block']);
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody(990, 'highest'))]);

        $this->postJson('/monitored', ['email' => 'jane@example.com'])->assertOk()->assertJson(['outcome' => 'flagged']);
    }

    public function test_api_errors_let_the_submission_through(): void
    {
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response('', 500)]);

        $this->postJson('/contact', ['email' => 'jane@example.com'])->assertOk()->assertJson(['outcome' => 'error']);
    }

    public function test_get_requests_are_not_checked(): void
    {
        Http::fake();

        $this->get('/register')->assertOk()->assertJson(['outcome' => null]);
        Http::assertNothingSent();
    }

    public function test_unknown_mode_parameter_is_a_developer_error(): void
    {
        $this->withoutExceptionHandling();
        $this->expectException(\InvalidArgumentException::class);

        $this->postJson('/bad-mode', ['email' => 'jane@example.com']);
    }

    public function test_rule_reuses_the_middleware_decision(): void
    {
        Http::fake([FraudProtectionClient::ENDPOINT => Http::response(self::fraudBody())]);

        $this->postJson('/with-rule', ['email' => 'jane@example.com'])->assertOk();

        Http::assertSentCount(1);
    }

    public function test_the_alias_is_registered(): void
    {
        $this->assertArrayHasKey('opportify.check', Route::getMiddleware());
    }
}
