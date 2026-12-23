<?php

namespace Tests\Feature;

use App\Services\NotificationService\SmsService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SailupSmsServiceTest extends TestCase
{
    public function test_it_sends_sms_using_the_sailup_sms_api(): void
    {
        Config::set('services.sms.api_key', 'sailup_test-api-key');
        Config::set('services.sms.sender', 'LocalPro');
        Http::fake([
            'api.sailup.io/v1/sms/' => Http::response([
                'count' => 1,
                'total_quantity' => 1,
                'messages' => [
                    ['id' => 'message-123', 'status' => 'queued', 'delivery_status' => 'pending'],
                ],
            ], 202),
        ]);

        $result = (new SmsService())->send('0241234567', 'Booking confirmed');

        $this->assertSame(['success' => true, 'message_id' => 'message-123'], $result);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.sailup.io/v1/sms/'
            && $request->hasHeader('Authorization', 'Bearer sailup_test-api-key')
            && $request['to'] === ['0241234567']
            && $request['from'] === 'LocalPro'
            && $request['body'] === 'Booking confirmed');
    }

    public function test_it_reports_sailup_api_rejections_without_exposing_provider_details(): void
    {
        Config::set('services.sms.api_key', 'sailup_test-api-key');
        Config::set('services.sms.sender', 'LocalPro');
        Http::fake([
            'api.sailup.io/v1/sms/' => Http::response([
                'detail' => 'Sensitive provider response',
            ], 400),
        ]);

        $result = (new SmsService())->send('0241234567', 'Booking confirmed');

        $this->assertSame(['success' => false, 'error' => 'SMS API error.'], $result);
        Http::assertSentCount(1);
    }

    public function test_it_rejects_success_responses_without_a_message_id(): void
    {
        Config::set('services.sms.api_key', 'sailup_test-api-key');
        Config::set('services.sms.sender', 'LocalPro');
        Http::fake([
            'api.sailup.io/v1/sms/' => Http::response(['messages' => []], 202),
        ]);

        $result = (new SmsService())->send('0241234567', 'Booking confirmed');

        $this->assertSame(['success' => false, 'error' => 'SMS send failed.'], $result);
    }
}
