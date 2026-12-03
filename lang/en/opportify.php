<?php

// Messages shown to visitors when a submission is rejected. Publish with
// `php artisan vendor:publish --tag=opportify-lang` to translate or reword
// them, or override single messages in config/opportify.php (`messages`).
// Never show the score, the level, factor codes or the word "fraud".

return [
    'email_correction' => 'Did you mean :suggestion? Please confirm your email address.',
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
