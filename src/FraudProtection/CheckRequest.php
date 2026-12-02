<?php

namespace Opportify\Laravel\FraudProtection;

use Opportify\Laravel\Support\Text;

/**
 * The data sent to the Fraud Protection API for one submission.
 *
 * Every property is optional except the submission type, but the API needs at
 * least an email address or an IP address (see {@see isCheckable()}).
 * Listeners of {@see \Opportify\Laravel\Events\CheckingSubmission}
 * may change these properties, for example to remove a field before it is sent.
 */
class CheckRequest
{
    /** Longest email address the API accepts. */
    public const MAX_EMAIL_LENGTH = 320;

    /** `message` is shortened to this many characters to stay well inside the API's 64 KB body limit. */
    public const MAX_MESSAGE_LENGTH = 10000;

    /** Every other text field is shortened to this many characters. */
    public const MAX_FIELD_LENGTH = 1000;

    /** Longest `formData` key the API accepts. */
    public const MAX_FORM_DATA_KEY_LENGTH = 100;

    /** Most `formData` keys the API accepts. */
    public const MAX_FORM_DATA_KEYS = 20;

    /** Longest `opportifyToken` the API accepts. */
    public const MAX_TOKEN_LENGTH = 2048;

    /** Longest `opportifyFormUUID` the API accepts. */
    public const MAX_FORM_UUID_LENGTH = 255;

    /** Longest `origin` hostname the API accepts. */
    public const MAX_ORIGIN_LENGTH = 253;

    /**
     * Request properties and the API field each one is sent as.
     */
    private const FIELDS = [
        'email' => 'email',
        'userIp' => 'userIp',
        'firstName' => 'firstName',
        'lastName' => 'lastName',
        'fullName' => 'fullName',
        'username' => 'username',
        'phone' => 'phone1',
        'phone2' => 'phone2',
        'companyName' => 'companyName',
        'website' => 'website',
        'subject' => 'subject',
        'message' => 'message',
        'address1' => 'address1',
        'address2' => 'address2',
        'city' => 'city',
        'region' => 'region',
        'country' => 'country',
        'postalCode' => 'postalCode',
    ];

    public ?string $email = null;

    public ?string $userIp = null;

    public ?string $firstName = null;

    public ?string $lastName = null;

    public ?string $fullName = null;

    public ?string $username = null;

    public ?string $phone = null;

    /** Secondary or alternate phone number. */
    public ?string $phone2 = null;

    public ?string $companyName = null;

    public ?string $website = null;

    public ?string $subject = null;

    public ?string $message = null;

    public ?string $address1 = null;

    public ?string $address2 = null;

    public ?string $city = null;

    public ?string $region = null;

    public ?string $country = null;

    public ?string $postalCode = null;

    /**
     * Request Context read from the visitor's HTTP request: the reserved
     * `formData` keys listed in {@see RequestContext::HEADERS}. Other keys are
     * ignored. Set by {@see FraudProtection::createRequest()}.
     *
     * @var array<string, string>
     */
    public array $requestContext = [];

    /**
     * Additional form fields to send as `formData` (string values only).
     * Request Context keys take priority: a key that is also in
     * {@see $requestContext} is ignored, and only as many keys are sent as fit
     * in the API's limit of {@see MAX_FORM_DATA_KEYS}.
     *
     * @var array<string, mixed>
     */
    public array $formData = [];

    /**
     * Token written into the form by the Opportify browser script, when present.
     * Sent only together with {@see $opportifyFormUUID} and {@see $origin}.
     */
    public ?string $opportifyToken = null;

    /**
     * Form identifier written into the form by the Opportify browser script.
     * Sent only together with {@see $opportifyToken} and {@see $origin}.
     */
    public ?string $opportifyFormUUID = null;

    /**
     * Hostname of the page the form was submitted from. Sent only together
     * with {@see $opportifyToken} and {@see $opportifyFormUUID}: the API
     * validates the token only when all three are present.
     */
    public ?string $origin = null;

    public function __construct(
        public SubmissionType $submissionType,
    ) {
    }

    /**
     * Whether the request has the minimum data the API needs (an email address
     * or an IP address).
     */
    public function isCheckable(): bool
    {
        $payload = $this->toPayload();

        return isset($payload['email']) || isset($payload['userIp']);
    }

    /**
     * Builds the JSON body for `POST /fraud/analyze`.
     *
     * Empty values are left out, invalid email and IP addresses are dropped,
     * and long values are shortened.
     *
     * @return array<string, string|array<string, string>>
     */
    public function toPayload(): array
    {
        $payload = [];

        foreach (self::FIELDS as $property => $apiField) {
            $max = $property === 'message' ? self::MAX_MESSAGE_LENGTH : self::MAX_FIELD_LENGTH;
            $value = $property === 'message'
                ? Text::clean($this->{$property}, $max, true)
                : Text::clean($this->{$property}, $max);

            if ($value !== null) {
                $payload[$apiField] = $value;
            }
        }

        if (isset($payload['email'])
            && (mb_strlen($payload['email']) > self::MAX_EMAIL_LENGTH || ! str_contains($payload['email'], '@'))) {
            unset($payload['email']);
        }

        if (isset($payload['userIp']) && filter_var($payload['userIp'], FILTER_VALIDATE_IP) === false) {
            unset($payload['userIp']);
        }

        $formData = $this->buildFormData();
        if ($formData !== []) {
            $payload['formData'] = $formData;
        }

        $token = self::cleanToken($this->opportifyToken, self::MAX_TOKEN_LENGTH);
        $formUuid = self::cleanToken($this->opportifyFormUUID, self::MAX_FORM_UUID_LENGTH);
        $origin = self::normalizeOrigin($this->origin);
        if ($token !== null && $formUuid !== null && $origin !== null) {
            $payload['opportifyToken'] = $token;
            $payload['opportifyFormUUID'] = $formUuid;
            $payload['origin'] = $origin;
        }

        $payload['submissionType'] = $this->submissionType->value;

        return $payload;
    }

    /**
     * The `formData` map: Request Context keys first, then {@see $formData},
     * at most {@see MAX_FORM_DATA_KEYS} keys with values of at most
     * {@see RequestContext::MAX_VALUE_LENGTH} characters.
     *
     * @return array<string, string>
     */
    public function buildFormData(): array
    {
        $formData = [];

        foreach (array_keys(RequestContext::HEADERS) as $key) {
            $value = $this->requestContext[$key] ?? null;
            $value = is_string($value) ? RequestContext::cleanValue($value) : null;
            if ($value !== null) {
                $formData[$key] = $value;
            }
        }

        foreach ($this->formData as $key => $value) {
            if (count($formData) >= self::MAX_FORM_DATA_KEYS) {
                break;
            }

            $key = trim((string) $key);
            if ($key === '' || mb_strlen($key) > self::MAX_FORM_DATA_KEY_LENGTH
                || isset($formData[$key]) || isset(RequestContext::HEADERS[$key])) {
                continue;
            }

            $text = Text::clean($value, RequestContext::MAX_VALUE_LENGTH);
            $text = $text === null ? null : RequestContext::cleanValue($text);
            if ($text !== null) {
                $formData[$key] = $text;
            }
        }

        return $formData;
    }

    /**
     * Reduces a URL or host to a bare hostname (no scheme, path or port).
     */
    public static function normalizeOrigin(?string $origin): ?string
    {
        $origin = trim((string) $origin);
        if ($origin === '') {
            return null;
        }

        $host = str_contains($origin, '://')
            ? parse_url($origin, PHP_URL_HOST)
            : parse_url('http://'.$origin, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        $host = strtolower(trim($host, '[]'));

        return strlen($host) > self::MAX_ORIGIN_LENGTH ? null : $host;
    }

    /**
     * A browser script value as posted, or null when it is empty, too long or
     * not a single printable token. Tokens are never shortened, because a
     * shortened token cannot be verified.
     */
    private static function cleanToken(?string $value, int $maxLength): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || strlen($value) > $maxLength || preg_match('/^[\x21-\x7E]+$/', $value) !== 1) {
            return null;
        }

        return $value;
    }
}
