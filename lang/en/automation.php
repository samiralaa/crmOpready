<?php

declare(strict_types=1);

return [
    'saved' => 'Rule saved.',
    'deleted' => 'Rule deleted.',
    'default_activity' => 'Follow up',
    'done' => [
        'assigned' => 'Assigned to :name',
        'set_field' => ':field updated',
        'activity' => 'Activity :number created',
        'notified' => 'Notified :count',
        'nobody' => 'Nobody to notify',
        'whatsapp' => 'WhatsApp message sent to :phone',
    ],
    'errors' => [
        'no_user' => 'No active user to assign to.',
        'no_record' => 'This action needs a record.',
        'no_template' => 'WhatsApp template not found.',
        'no_actor' => 'No active system manager to run the rule.',
        'no_status' => 'This document type has no status.',
        'action_user' => 'Choose the user.',
        'action_field' => 'Choose a valid field.',
        'action_subject' => 'Enter the activity subject.',
        'action_title' => 'Enter the notification text.',
        'action_template' => 'Choose the WhatsApp template.',
        'action_text' => 'Enter the message text.',
        'condition_field' => 'Invalid condition field.',
    ],
];
