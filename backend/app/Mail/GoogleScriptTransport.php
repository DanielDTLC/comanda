<?php

namespace App\Mail;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;

/** Envia desde una cuenta de Gmail por HTTPS, con el script de docs/correo-gmail.gs. */
class GoogleScriptTransport extends AbstractTransport
{
    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $to = implode(',', array_map(fn (Address $a) => $a->getAddress(), $email->getTo()));
        $html = (string) $email->getHtmlBody();

        $response = Http::connectTimeout(5)->timeout(40)->post((string) config('services.google_mail.url'), [
            'token' => config('services.google_mail.token'),
            'id' => hash('sha256', $to.$email->getSubject().$html), // el mismo en cada reintento
            'to' => $to,
            'name' => $email->getFrom()[0]->getName(),
            'subject' => $email->getSubject(),
            'html' => $html,
            'text' => trim(preg_replace('/\s*\n\s*/', "\n", html_entity_decode(strip_tags($html)))),
            'attachments' => array_map(fn ($part) => [
                'name' => $part->getFilename(),
                'type' => $part->getMediaType().'/'.$part->getMediaSubtype(),
                'data' => base64_encode($part->getBody()),
            ], $email->getAttachments()),
        ]);

        // Google responde 200 incluso cuando el script falla: lo que vale es "ok"
        if ($response->json('ok') !== true) {
            throw new TransportException('Gmail no envió el correo: '.($response->json('error') ?? "respuesta {$response->status()} inesperada"));
        }
    }

    public function __toString(): string
    {
        return 'google';
    }
}
