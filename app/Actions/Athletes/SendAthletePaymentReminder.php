<?php

namespace App\Actions\Athletes;

use App\Actions\Sms\SendSms;
use App\Actions\Visits\SendVisitReminder;
use App\Models\Athlete;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;

class SendAthletePaymentReminder
{
    public function __construct(private SendSms $sendSms) {}

    /**
     * Text the athlete (or a minor's guardian) what they owe and stamp
     * `payment_reminder_sent_at` on success. Returns whether the text was sent.
     */
    public function __invoke(Athlete $athlete): bool
    {
        $to = SendVisitReminder::toE164($athlete->reminderPhone());

        if ($to === null || ! $athlete->sms_reminders_opt_in || ! SendVisitReminder::isConfigured()) {
            return false;
        }

        $unpaid = $athlete->visits()->unpaid()->pluck('amount');

        if ($unpaid->isEmpty()) {
            return false;
        }

        try {
            $response = ($this->sendSms)($to, self::message($athlete, $unpaid->count(), (float) $unpaid->sum()));
        } catch (ConnectionException) {
            Log::warning('Athlete payment reminder could not reach Twilio.', ['athlete_id' => $athlete->id]);

            return false;
        }

        if ($response->successful()) {
            $athlete->update(['payment_reminder_sent_at' => now()]);

            return true;
        }

        if ($response->json('code') === SendVisitReminder::TWILIO_UNSUBSCRIBED_ERROR) {
            $athlete->update(['sms_reminders_opt_in' => false]);

            return false;
        }

        Log::warning('Athlete payment reminder failed to send.', [
            'athlete_id' => $athlete->id,
            'status' => $response->status(),
            'twilio_code' => $response->json('code'),
        ]);

        return false;
    }

    /**
     * The reminder text: who, how many sessions and how much, with no health details.
     */
    public static function message(Athlete $athlete, int $sessions, float $total): string
    {
        return implode(' ', [
            __(':practice reminder: :name has :sessions unpaid training :noun totaling $:total.', [
                'practice' => config('notes.letterhead.practice'),
                'name' => $athlete->name,
                'sessions' => $sessions,
                'noun' => $sessions === 1 ? 'session' : 'sessions',
                'total' => number_format($total, 2),
            ]),
            __('Please pay at your next visit. Questions? Call :phone.', ['phone' => config('notes.letterhead.phone')]),
            __('Reply STOP to opt out.'),
        ]);
    }
}
