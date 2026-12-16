<?php

namespace App\Actions\Sms;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class SendSms
{
    /**
     * Text an E.164 number through Twilio's REST API.
     */
    public function __invoke(string $to, string $body): Response
    {
        $sid = config('services.twilio.sid');
        $from = (string) config('services.twilio.from');

        return Http::withBasicAuth($sid, config('services.twilio.token'))
            ->asForm()
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                'To' => $to,
                str_starts_with($from, 'MG') ? 'MessagingServiceSid' : 'From' => $from,
                'Body' => $body,
            ]);
    }
}
