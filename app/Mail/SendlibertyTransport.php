<?php

namespace App\Mail;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;

class SendlibertyTransport extends AbstractTransport
{
    public function __construct(
        private readonly string $apiKey,
        private readonly ?string $from,
    ) {
        parent::__construct();
    }

    public function __toString(): string
    {
        return 'sendliberty';
    }

    protected function doSend(SentMessage $message): void
    {
        if ($this->apiKey === '') {
            throw new TransportException('Sendliberty API key is missing.');
        }

        $email = $message->getOriginalMessage();
        if (!$email instanceof Email) {
            throw new TransportException('Sendliberty could not read the email message.');
        }

        $recipients = array_map(
            static fn ($address) => $address->getAddress(),
            $message->getEnvelope()->getRecipients(),
        );

        $from = $this->from;
        if ($from === null || $from === '') {
            $sender = $email->getFrom()[0] ?? null;
            $from = $sender ? $sender->toString() : null;
        }

        $payload = [
            'from' => $from,
            'to' => array_values($recipients),
            'subject' => $email->getSubject() ?? '',
            'html' => $email->getHtmlBody(),
            'text' => $email->getTextBody(),
        ];

        if (empty($payload['html']) && !empty($payload['text'])) {
            $payload['html'] = '<!doctype html><html><body><pre>'
                .htmlspecialchars($payload['text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                .'</pre></body></html>';
        }

        $response = Http::withToken($this->apiKey)
            ->acceptJson()
            ->asJson()
            ->timeout(30)
            ->retry(2, 1000, throw: false)
            ->post('https://sendliberty.com/api/send', array_filter(
                $payload,
                static fn ($value) => $value !== null && $value !== '',
            ));

        if (!$response->successful()) {
            $details = $response->json('message') ?? $response->body();
            throw new TransportException(
                sprintf('Sendliberty rejected the email (%d): %s', $response->status(), $details),
            );
        }

        $messageId = $response->json('messageId');
        if (is_string($messageId) && $messageId !== '') {
            $message->setMessageId($messageId);
            Log::info('Sendliberty accepted email', ['message_id' => $messageId]);
        }
    }
}
