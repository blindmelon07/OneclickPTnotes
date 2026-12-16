<?php

namespace App\Console\Commands;

use App\Actions\Visits\SendVisitReminder;
use App\Models\Patient;
use App\Models\Visit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('visits:send-reminders')]
#[Description('Text opted-in patients a reminder for visits in the next 24 hours')]
class SendVisitReminders extends Command
{
    /**
     * How far ahead of a visit its reminder goes out.
     */
    public const HOURS_BEFORE = 24;

    /**
     * Execute the console command.
     */
    public function handle(SendVisitReminder $sendVisitReminder): int
    {
        if (! SendVisitReminder::isConfigured()) {
            $this->warn('Twilio is not configured (TWILIO_SID, TWILIO_AUTH_TOKEN, TWILIO_FROM); no reminders sent.');

            return self::SUCCESS;
        }

        $sent = 0;

        Visit::query()
            ->whereNull('reminder_sent_at')
            ->whereBetween('scheduled_at', [now(), now()->addHours(self::HOURS_BEFORE)])
            ->whereHas('patient', fn (Builder $query) => $query
                ->where('status', Patient::STATUS_ACTIVE)
                ->where('sms_reminders_opt_in', true)
                ->whereNotNull('phone'))
            ->with(['patient', 'clinic'])
            ->each(function (Visit $visit) use ($sendVisitReminder, &$sent) {
                if ($sendVisitReminder($visit)) {
                    $sent++;
                }
            });

        $this->info("Sent {$sent} visit reminder(s).");

        return self::SUCCESS;
    }
}
