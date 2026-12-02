<?php

namespace Opportify\Laravel\Support;

/**
 * Plain-language descriptions of Fraud Protection factor codes.
 *
 * The API namespaces factor codes by source, for example
 * `email:disposable-domain` or `session:automation-tools`. Unknown codes are
 * turned into words so a new code never breaks the order view.
 */
final class FactorDescriber
{
    private const DESCRIPTIONS = [
        'insufficient-data' => 'Not enough signals for a confident assessment',
        'no-strong-risk-signals' => 'No strong risk signals found',
        'blocklisted-domain' => 'Email domain is on a blocklist',
        'disposable-domain' => 'Email uses a disposable address provider',
        'instant-bounce' => 'Email address does not accept mail',
        'domain-expired' => 'Email domain registration has expired',
        'no-mx-or-invalid' => 'Email domain has no valid mail servers',
        'spoofing-risk' => 'Email domain fails sender authentication checks',
        'catch-all-domain' => 'Email domain accepts mail for any address',
        'free-provider' => 'Email uses a free provider',
        'new-domain' => 'Email domain was registered recently',
        'typosquat-domain' => 'Email domain looks like a misspelling of a known domain',
        'gibberish-identifier' => 'Email address looks randomly generated',
        'role-address' => 'Email is a role address (for example info@)',
        'ip-blocklisted' => 'IP address is on a blocklist',
        'tor-exit-node' => 'IP address is a Tor exit node',
        'active-abuse-reports' => 'IP address has recent abuse reports',
        'open-proxy' => 'IP address is an open proxy',
        'vpn' => 'IP address belongs to a VPN',
        'high-risk-country' => 'IP address is in a higher-risk country',
        'cloud-hosting' => 'IP address belongs to a cloud hosting provider',
        'trusted-provider' => 'IP address belongs to a known, trusted network',
        'low-risk-country' => 'IP address is in a lower-risk country',
        'voip-number' => 'Phone number is a VoIP number',
        'invalid-phone-format' => 'Phone number format is invalid',
        'phone-ip-country-mismatch' => 'Phone country does not match the IP address country',
        'name-gibberish' => 'Name looks randomly generated',
        'invalid-format' => 'Email address format is invalid',
        'suspicious-format' => 'Email address format looks suspicious',
        'tagged-address' => 'Email address uses a +tag or sub-address',
        'young-domain' => 'Email domain is only a few months old',
        'domain-expiring-soon' => 'Email domain registration expires soon',
        'domain-recently-expired' => 'Email domain registration expired recently',
        'mailbox-full' => 'Email mailbox is full',
        'deliverability-unknown' => 'Email deliverability could not be confirmed',
        'insufficient-signal' => 'Not enough email signals for a confident assessment',
        'provider-unknown' => 'Email provider could not be identified',
        'noreply-detected' => 'Email is a no-reply address',
        'dns-misconfig' => 'Email domain DNS is misconfigured',
        'invalid-a-record' => 'Email domain has no valid web address record',
        'invalid-ssl' => 'Email domain has an invalid security certificate',
        'missing-auth-spf' => 'Email domain has no SPF sender policy',
        'invalid-auth-spf' => 'Email domain has an invalid SPF sender policy',
        'missing-auth-dkim' => 'Email domain has no DKIM signing',
        'missing-auth-dmarc' => 'Email domain has no DMARC policy',
        'alias-forwarder-mx' => 'Email domain forwards mail through an alias service',
        'security-gateway-mx' => 'Email domain receives mail through a security gateway',
        'transactional-relay-mx' => 'Email domain receives mail through a bulk sending service',
        'icloud-private-relay' => 'IP address belongs to iCloud Private Relay',
        'cloud-provider' => 'IP address belongs to a cloud provider',
        'unavailable' => 'Signal was unavailable for this check',
        'inconsistent' => 'Location signals are inconsistent with each other',
        'automation-hint' => 'Browser shows signs of automation',
        'automation-tools' => 'Browser automation tools were detected',
        'content-gibberish' => 'Submitted text looks randomly generated',
        'device-drift' => 'Device details changed during the session',
        'fingerprint-blocklisted' => 'Device is on a blocklist',
        'honeypot' => 'A hidden form field was filled in',
        'instant-submit' => 'Form was submitted almost instantly after loading',
        'missing-client-hints' => 'Browser did not send expected client hints',
        'multiple-pageloads' => 'Page was loaded many times in the same session',
        'no-device-fingerprint' => 'Device fingerprint was not available',
        'no-form-interaction' => 'Form was submitted without typing or clicking',
        'password-manager-fill' => 'Fields were filled by a password manager',
        'rapid-submit' => 'Form was submitted unusually fast',
        'sdk-ua-mismatch' => 'Browser details do not match the detection script',
        'suspicious-mouse' => 'Pointer movement looks automated',
        'token-invalid' => 'Browser token was missing or invalid',
        'token-reuse' => 'Browser token was reused',
        'typing-speed-anomaly' => 'Typing speed looks automated',
        'ua-mismatch' => 'Browser that submitted differs from the one that loaded the page',
        'client-fingerprint-blocklisted' => 'Device is on a blocklist',
        'client-hints-mismatch' => 'Browser client hints contradict its user agent',
        'tool-user-agent' => 'Request was made by a script or command-line tool',
        'anomaly' => 'Unusual volume of recent sign-ups',
        'signup-multi-email' => 'Several email addresses signed up from the same source',
    ];

    /**
     * Description for one factor code.
     */
    public static function describe(string $code): string
    {
        $code = trim($code);
        if (isset(self::DESCRIPTIONS[$code])) {
            return self::DESCRIPTIONS[$code];
        }

        $separator = strpos($code, ':');
        $bare = $separator === false ? $code : substr($code, $separator + 1);
        if (isset(self::DESCRIPTIONS[$bare])) {
            return self::DESCRIPTIONS[$bare];
        }

        return ucfirst(trim((string) preg_replace('/[-_]+/', ' ', $bare)));
    }

    /**
     * Descriptions for a list of factor codes, in the same order.
     *
     * @param  list<string>  $codes
     * @return list<string>
     */
    public static function describeAll(array $codes): array
    {
        return array_map(self::describe(...), $codes);
    }
}
