<?php

namespace App\Actions\Visits;

use App\Models\Visit;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendVisitReminder
{
    /**
     * Twilio's error code for a recipient who replied STOP. Twilio refuses to
     * deliver to them, so the patient's opt-in is cleared to stop retrying.
     */
    public const TWILIO_UNSUBSCRIBED_ERROR = 21610;

    /**
     * Text the patient a reminder for the visit through Twilio's REST API and
     * stamp `reminder_sent_at` on success. Returns whether the text was sent.
     *
     * The message deliberately carries no clinical detail (diagnosis, visit
     * type, therapist) — only the time and place — since SMS isn't a secure
     * channel for PHI.
     */
    public function __invoke(Visit $visit): bool
    {
        $visit->loadMissing(['patient', 'clinic']);

        $to = self::toE164($visit->patient->phone);

        if ($to === null) {
            Log::warning('Visit reminder skipped: patient phone is not a valid US number.', ['visit_id' => $visit->id]);

            return false;
        }

        $sid = config('services.twilio.sid');
        $from = (string) config('services.twilio.from');

        $response = Http::withBasicAuth($sid, config('services.twilio.token'))
            ->asForm()
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                'To' => $to,
                str_starts_with($from, 'MG') ? 'MessagingServiceSid' : 'From' => $from,
                'Body' => self::message($visit),
            ]);

        if ($response->successful()) {
            $visit->update(['reminder_sent_at' => now()]);

            return true;
        }

        if ($response->json('code') === self::TWILIO_UNSUBSCRIBED_ERROR) {
            $visit->patient->update(['sms_reminders_opt_in' => false]);

            return false;
        }

        Log::warning('Visit reminder failed to send.', [
            'visit_id' => $visit->id,
            'status' => $response->status(),
            'twilio_code' => $response->json('code'),
        ]);

        return false;
    }

    /**
     * The reminder text: when and where, plus the opt-out instruction carriers require.
     */
    public static function message(Visit $visit): string
    {
        $message = __(':app reminder: you have an appointment on :date at :time', [
            'app' => config('app.name'),
            'date' => $visit->scheduled_at->format('D, M j'),
            'time' => $visit->scheduled_at->format('g:i A'),
        ]);

        if ($visit->clinic) {
            $message .= ' '.__('at :clinic', [
                'clinic' => collect([$visit->clinic->name, $visit->clinic->address])->filter()->implode(', '),
            ]);
        }

        $message .= '.';

        if ($visit->clinic?->phone) {
            $message .= ' '.__('To reschedule, call :phone.', ['phone' => $visit->clinic->phone]);
        }

        return $message.' '.__('Reply STOP to opt out.');
    }

    /**
     * Normalize a free-form US phone number ("(555) 123-4567", "555.123.4567",
     * "+1 555 123 4567") to E.164, or null when it can't be one.
     */
    public static function toE164(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        if (strlen($digits) === 10) {
            return '+1'.$digits;
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            return '+'.$digits;
        }

        return null;
    }

    /**
     * Whether Twilio credentials are configured at all.
     */
    public static function isConfigured(): bool
    {
        return filled(config('services.twilio.sid'))
            && filled(config('services.twilio.token'))
            && filled(config('services.twilio.from'));
    }
}
