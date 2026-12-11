<?php

declare(strict_types=1);

return [
    'types' => [
        'image' => 'Photo',
        'document' => 'File',
        'audio' => 'Voice message',
        'video' => 'Video',
        'location' => 'Location',
        'other' => 'Unsupported message',
    ],
    'errors' => [
        'not_configured' => 'WhatsApp is not connected: add the access token in settings.',
        'window_closed' => 'More than 24 hours since the customer last wrote; WhatsApp only allows an approved template.',
        'send_failed' => 'Message not sent: :error',
        'bad_phone' => 'Invalid phone number.',
        'no_channel' => 'WhatsApp is not set up yet. Ask a system manager to set it up in Settings → WhatsApp.',
        'no_phone' => 'This record has no mobile or WhatsApp number.',
        'assigned_to_other' => 'This conversation is assigned to a colleague.',
        'token_required' => 'An access token is required to connect a real WhatsApp number.',
        'number_taken' => 'This number is connected to another company on the platform.',
    ],
    'lead_created' => 'Lead created from the conversation.',
    'settings_saved' => 'WhatsApp settings saved.',
    'templates_synced' => ':count templates synced.',
    'simulated' => 'Test message received — open the WhatsApp inbox.',
    'quote_message' => "Hello :name,\nQuote :number for :total :currency is ready. You can view and print it here:\n:link",
];
