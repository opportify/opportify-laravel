<?php

namespace Opportify\Laravel\Tests\Unit;

use Opportify\Laravel\FraudProtection\CheckRequest;
use Opportify\Laravel\FraudProtection\SubmissionType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CheckRequestTest extends TestCase
{
    public function test_builds_payload_with_api_field_names_and_without_empty_values(): void
    {
        $request = new CheckRequest(SubmissionType::Registration);
        $request->email = ' jane@example.com ';
        $request->userIp = '203.0.113.10';
        $request->firstName = 'Jane';
        $request->lastName = '';
        $request->phone = '+1 555 0100';
        $request->postalCode = null;

        $this->assertSame([
            'email' => 'jane@example.com',
            'userIp' => '203.0.113.10',
            'firstName' => 'Jane',
            'phone1' => '+1 555 0100',
            'submissionType' => 'registration',
        ], $request->toPayload());
    }

    public function test_uses_documented_submission_type_values(): void
    {
        $this->assertSame('contactForm', (new CheckRequest(SubmissionType::ContactForm))->toPayload()['submissionType']);
        $this->assertSame('checkout', (new CheckRequest(SubmissionType::Checkout))->toPayload()['submissionType']);
    }

    public function test_invalid_ip_and_email_are_dropped(): void
    {
        $request = new CheckRequest(SubmissionType::ContactForm);
        $request->email = 'not-an-email';
        $request->userIp = '999.1.1.1';

        $payload = $request->toPayload();

        $this->assertArrayNotHasKey('email', $payload);
        $this->assertArrayNotHasKey('userIp', $payload);
        $this->assertFalse($request->isCheckable());
    }

    public function test_email_longer_than_api_limit_is_dropped(): void
    {
        $request = new CheckRequest(SubmissionType::Registration);
        $request->email = str_repeat('a', 320).'@example.com';

        $this->assertArrayNotHasKey('email', $request->toPayload());
    }

    public function test_ipv6_is_accepted(): void
    {
        $request = new CheckRequest(SubmissionType::Registration);
        $request->userIp = '2001:db8::1';

        $this->assertTrue($request->isCheckable());
        $this->assertSame('2001:db8::1', $request->toPayload()['userIp']);
    }

    public function test_long_values_are_shortened(): void
    {
        $request = new CheckRequest(SubmissionType::ContactForm);
        $request->email = 'jane@example.com';
        $request->subject = str_repeat('s', CheckRequest::MAX_FIELD_LENGTH + 50);
        $request->message = str_repeat('m', CheckRequest::MAX_MESSAGE_LENGTH + 50);

        $payload = $request->toPayload();

        $this->assertSame(str_repeat('s', CheckRequest::MAX_FIELD_LENGTH), $payload['subject']);
        $this->assertSame(str_repeat('m', CheckRequest::MAX_MESSAGE_LENGTH), $payload['message']);
    }

    public function test_message_keeps_line_breaks(): void
    {
        $request = new CheckRequest(SubmissionType::ContactForm);
        $request->message = "Line one\r\nLine two";

        $this->assertSame("Line one\nLine two", $request->toPayload()['message']);
    }

    public function test_browser_token_form_uuid_and_origin_are_sent_together(): void
    {
        $request = new CheckRequest(SubmissionType::Registration);
        $request->email = 'jane@example.com';
        $request->opportifyToken = 'opptok_v1.abc.def';
        $request->opportifyFormUUID = 'f47ac10b-58cc-4372-a567-0e02b2c3d479';
        $request->origin = 'https://Shop.Example.com:8443/register?x=1';

        $payload = $request->toPayload();

        $this->assertSame('opptok_v1.abc.def', $payload['opportifyToken']);
        $this->assertSame('f47ac10b-58cc-4372-a567-0e02b2c3d479', $payload['opportifyFormUUID']);
        $this->assertSame('shop.example.com', $payload['origin']);
    }

    /**
     * @return iterable<string, array{?string, ?string, ?string}>
     */
    public static function incompleteTokenTriples(): iterable
    {
        yield 'token only' => ['opptok_v1.abc', null, null];
        yield 'token and form uuid' => ['opptok_v1.abc', 'form-1', null];
        yield 'token and origin' => ['opptok_v1.abc', null, 'example.com'];
        yield 'form uuid and origin' => [null, 'form-1', 'example.com'];
        yield 'origin only' => [null, null, 'example.com'];
        yield 'empty token' => ['  ', 'form-1', 'example.com'];
        yield 'invalid origin' => ['opptok_v1.abc', 'form-1', 'https://'];
        yield 'token too long' => [str_repeat('t', CheckRequest::MAX_TOKEN_LENGTH + 1), 'form-1', 'example.com'];
        yield 'form uuid too long' => ['opptok_v1.abc', str_repeat('f', CheckRequest::MAX_FORM_UUID_LENGTH + 1), 'example.com'];
        yield 'token with spaces' => ['opptok v1', 'form-1', 'example.com'];
    }

    #[DataProvider('incompleteTokenTriples')]
    public function test_browser_fields_are_left_out_unless_all_three_are_valid(?string $token, ?string $formUuid, ?string $origin): void
    {
        $request = new CheckRequest(SubmissionType::Registration);
        $request->email = 'jane@example.com';
        $request->opportifyToken = $token;
        $request->opportifyFormUUID = $formUuid;
        $request->origin = $origin;

        $payload = $request->toPayload();

        $this->assertArrayNotHasKey('opportifyToken', $payload);
        $this->assertArrayNotHasKey('opportifyFormUUID', $payload);
        $this->assertArrayNotHasKey('origin', $payload);
    }

    public function test_long_token_is_sent_whole(): void
    {
        $token = 'opptok_v1.'.str_repeat('a', 1500);
        $request = new CheckRequest(SubmissionType::Registration);
        $request->email = 'jane@example.com';
        $request->opportifyToken = $token;
        $request->opportifyFormUUID = 'form-1';
        $request->origin = 'example.com';

        $this->assertSame($token, $request->toPayload()['opportifyToken']);
    }

    public function test_request_context_is_sent_as_form_data(): void
    {
        $request = new CheckRequest(SubmissionType::Registration);
        $request->email = 'jane@example.com';
        $request->requestContext = [
            'referer' => 'https://example.com/signup',
            'user_agent' => 'Mozilla/5.0',
            'accept_language' => '',
            'unknown_key' => 'ignored',
        ];

        $this->assertSame([
            'user_agent' => 'Mozilla/5.0',
            'referer' => 'https://example.com/signup',
        ], $request->toPayload()['formData']);
    }

    public function test_form_data_is_left_out_when_empty(): void
    {
        $request = new CheckRequest(SubmissionType::Registration);
        $request->email = 'jane@example.com';
        $request->formData = ['empty' => '  ', '' => 'no key'];

        $this->assertArrayNotHasKey('formData', $request->toPayload());
    }

    public function test_form_data_stays_within_20_keys_with_request_context_first(): void
    {
        $request = new CheckRequest(SubmissionType::ContactForm);
        $request->email = 'jane@example.com';
        $request->requestContext = [
            'user_agent' => 'Mozilla/5.0',
            'accept_language' => 'en',
            'referer' => 'https://example.com/contact',
            'sec_ch_ua' => '"Chromium";v="142"',
            'sec_ch_ua_platform' => '"Windows"',
            'sec_ch_ua_mobile' => '?0',
        ];
        $request->formData = ['user_agent' => 'spoofed by a form field'];
        for ($i = 1; $i <= 25; $i++) {
            $request->formData['field_'.$i] = 'value '.$i;
        }

        $formData = $request->toPayload()['formData'];

        $this->assertIsArray($formData);
        $this->assertCount(CheckRequest::MAX_FORM_DATA_KEYS, $formData);
        $this->assertSame('Mozilla/5.0', $formData['user_agent']);
        $this->assertSame(['user_agent', 'accept_language', 'referer', 'sec_ch_ua', 'sec_ch_ua_platform', 'sec_ch_ua_mobile'], array_slice(array_keys($formData), 0, 6));
        $this->assertSame('value 14', $formData['field_14']);
        $this->assertArrayNotHasKey('field_15', $formData);
    }

    public function test_form_data_values_are_strings_of_at_most_512_characters(): void
    {
        $request = new CheckRequest(SubmissionType::ContactForm);
        $request->email = 'jane@example.com';
        $request->formData = [
            'long' => str_repeat('x', 700),
            'number' => 42,
            'list' => ['a', 'b'],
            str_repeat('k', 101) => 'key too long',
        ];

        $formData = $request->toPayload()['formData'];

        $this->assertIsArray($formData);
        $this->assertSame(512, strlen($formData['long']));
        $this->assertSame('42', $formData['number']);
        $this->assertSame('a b', $formData['list']);
        $this->assertCount(3, $formData);
    }

    public function test_phone2_is_sent(): void
    {
        $request = new CheckRequest(SubmissionType::ContactForm);
        $request->email = 'jane@example.com';
        $request->phone = '+14155551234';
        $request->phone2 = '+14155559876';

        $payload = $request->toPayload();

        $this->assertSame('+14155551234', $payload['phone1']);
        $this->assertSame('+14155559876', $payload['phone2']);
    }

    public function test_normalize_origin(): void
    {
        $this->assertSame('example.com', CheckRequest::normalizeOrigin('example.com'));
        $this->assertSame('example.com', CheckRequest::normalizeOrigin('example.com:8080'));
        $this->assertSame('example.com', CheckRequest::normalizeOrigin('http://EXAMPLE.com/path'));
        $this->assertNull(CheckRequest::normalizeOrigin(''));
        $this->assertNull(CheckRequest::normalizeOrigin(null));
    }

    public function test_request_without_email_or_ip_is_not_checkable(): void
    {
        $request = new CheckRequest(SubmissionType::ContactForm);
        $request->fullName = 'Jane Doe';
        $request->message = 'Hello';

        $this->assertFalse($request->isCheckable());
    }
}
