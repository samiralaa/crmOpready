<?php

declare(strict_types=1);

return [
    'invite' => [
        'subject' => 'Invitation to join :company',
        'greeting' => 'Hello :name,',
        'line' => ':inviter added you to the :company workspace. Choose your password to get started.',
        'action' => 'Choose password',
        'expiry' => 'The link is valid for 7 days and works once.',
        'welcome' => 'Welcome! Your password is saved and you are signed in.',
    ],
    'reset' => [
        'subject' => 'Reset your password',
        'line' => 'We received a request to reset the password for your account.',
        'action' => 'Set a new password',
        'expiry' => 'The link is valid for 60 minutes.',
        'ignore' => 'If you did not ask for this, ignore this email.',
        'sent' => 'If this email is registered, a reset link will arrive in a few minutes.',
        'invalid' => 'This link is invalid or has expired. Ask for a new one.',
        'done' => 'Password changed and you are signed in.',
    ],
];
