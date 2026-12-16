<?php

namespace App\Console\Commands;

use App\Actions\Athletes\SendAthletePaymentReminder;
use App\Actions\Visits\SendVisitReminder;
use App\Models\Athlete;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('athletes:send-payment-reminders')]
#[Description('Text opted-in athletes who have unpaid training sessions')]
class SendAthletePaymentReminders extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(SendAthletePaymentReminder $sendPaymentReminder): int
    {
        if (! SendVisitReminder::isConfigured()) {
            $this->warn('Twilio is not configured (TWILIO_SID, TWILIO_AUTH_TOKEN, TWILIO_FROM); no reminders sent.');

            return self::SUCCESS;
        }

        $sent = Athlete::query()
            ->dueForPaymentReminder()
            ->get()
            ->filter(fn (Athlete $athlete): bool => $sendPaymentReminder($athlete))
            ->count();

        $this->info("Sent {$sent} payment reminder(s).");

        return self::SUCCESS;
    }
}
