<?php

namespace Opportify\Laravel\Tests\Feature;

use Opportify\Laravel\FraudProtection\FraudProtection;
use Opportify\Laravel\FraudProtection\Guidance;
use Opportify\Laravel\Tests\TestCase;

final class MessagesTest extends TestCase
{
    /**
     * The default texts, exactly as published in the guide.
     */
    private const DEFAULTS = [
        'email_correction' => 'Did you mean jane@gmail.com? Please confirm your email address.',
        'email_invalid' => 'The email address provided does not look valid. Please review it.',
        'email_disposable' => 'Temporary or disposable email addresses are not accepted. Please use a permanent email address.',
        'email_noreply' => 'This address cannot receive replies. Please use an email address you can check.',
        'email_undeliverable' => 'We could not confirm this email address with the provider. Could you double-check it?',
        'email_role' => 'This looks like a shared inbox. For your account, please use a personal email address.',
        'network_high_risk' => 'The connection you are using was flagged as high risk. Please switch to your regular internet connection to continue.',
        'network_blocklisted' => 'Your connection was flagged for suspicious activity. Please try a different network or contact support.',
        'network_unverified' => 'We could not verify your connection. Please try again from a standard home or office network.',
        'generic' => "We couldn't verify some of the details you entered. Please check them and try again.",
    ];

    public function test_default_texts(): void
    {
        $fraud = $this->laravel()->make(FraudProtection::class);

        foreach (Guidance::KEYS as $key) {
            $this->assertSame(self::DEFAULTS[$key], $fraud->message($key, ['suggestion' => 'jane@gmail.com']), $key);
        }
    }

    public function test_config_overrides_win_and_blocked_message_is_the_generic_override(): void
    {
        $fraud = $this->laravel()->make(FraudProtection::class);

        config(['opportify.fraud.blocked_message' => 'Legacy text.']);
        $this->assertSame('Legacy text.', $fraud->message(Guidance::GENERIC));

        config(['opportify.messages.generic' => 'New text.', 'opportify.messages.email_correction' => 'Typo? Try {suggestion}.']);
        $this->assertSame('New text.', $fraud->blockedMessage());
        $this->assertSame('Typo? Try jane@gmail.com.', $fraud->message(Guidance::EMAIL_CORRECTION, ['suggestion' => 'jane@gmail.com']));
    }

    public function test_messages_never_mention_scores_or_fraud(): void
    {
        foreach (self::DEFAULTS as $text) {
            $this->assertDoesNotMatchRegularExpression('/fraud|score|risk level|factor/i', $text);
        }
    }
}
