<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Clinic Timezone
    |--------------------------------------------------------------------------
    |
    | Timestamps are stored in UTC. The training board decides what "today" is,
    | shows visit times, and schedules reminders in this timezone.
    |
    */

    'timezone' => env('ATHLETES_TIMEZONE', 'America/Los_Angeles'),

    /*
    |--------------------------------------------------------------------------
    | Payment Reminders
    |--------------------------------------------------------------------------
    |
    | An unpaid session is texted about this many days after the visit, then
    | again at the repeat interval until it is paid.
    |
    */

    'reminders' => [
        'send_at' => env('ATHLETES_REMINDER_TIME', '10:00'),
        'after_days' => (int) env('ATHLETES_REMINDER_AFTER_DAYS', 1),
        'repeat_days' => (int) env('ATHLETES_REMINDER_REPEAT_DAYS', 7),
    ],

];
