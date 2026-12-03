<?php

namespace App\Sri;

use App\Enums\InvoiceStatus;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Servicios web del SRI: recepcion y autorizacion, en los ambientes de pruebas y produccion. */
class SriClient
{
    /** 43: ya la tiene registrada. 70: ya la esta procesando. En ambos casos basta con consultar la autorizacion. */
    private const ALREADY_SENT = ['43', '70'];

    /** @return array{InvoiceStatus, ?string} */
    public function send(string $mode, string $xml): array
    {
        $answer = $this->call($mode, 'RecepcionComprobantesOffline', 'recepcion', 'validarComprobante', '<xml>'.base64_encode($xml).'</xml>');
        $codes = array_map(fn ($n) => trim($n->textContent), iterator_to_array($answer->query('//identificador')));

        if ($answer->evaluate('string(//estado)') === 'RECIBIDA' || array_intersect($codes, self::ALREADY_SENT)) {
            return [InvoiceStatus::Received, null];
        }
        if ($answer->evaluate('string(//estado)') !== 'DEVUELTA') {
            throw new RuntimeException('El SRI respondió algo inesperado al recibir la factura');
        }

        return [InvoiceStatus::Rejected, $this->messages($answer)];
    }

    /** @return array{InvoiceStatus, ?string, ?string} estado, mensajes y fecha de autorizacion */
    public function authorization(string $mode, string $accessKey): array
    {
        $answer = $this->call($mode, 'AutorizacionComprobantesOffline', 'autorizacion', 'autorizacionComprobante', "<claveAccesoComprobante>{$accessKey}</claveAccesoComprobante>");

        return match ($answer->evaluate('string(//autorizacion[last()]/estado)')) {
            'AUTORIZADO' => [InvoiceStatus::Authorized, $this->messages($answer) ?: null, $answer->evaluate('string(//autorizacion[last()]/fechaAutorizacion)')],
            'NO AUTORIZADO', 'RECHAZADO', 'RECHAZADA' => [InvoiceStatus::Rejected, $this->messages($answer), null],
            default => [InvoiceStatus::Received, null, null], // sigue en proceso: puede tardar hasta 24 horas
        };
    }

    private function call(string $mode, string $service, string $namespace, string $operation, string $body): DOMXPath
    {
        $host = config("services.sri.hosts.{$mode}") ?? throw new RuntimeException("SRI_MODE no válido: {$mode}");
        $envelope = '<?xml version="1.0" encoding="UTF-8"?><soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ec="http://ec.gob.sri.ws.'.$namespace.'">'
            ."<soapenv:Body><ec:{$operation}>{$body}</ec:{$operation}></soapenv:Body></soapenv:Envelope>";

        $response = Http::connectTimeout(5)->timeout(30)->withHeaders(['SOAPAction' => '""'])
            ->withBody($envelope, 'text/xml; charset=utf-8')
            ->post("{$host}/comprobantes-electronicos-ws/{$service}")->throw();

        $doc = new DOMDocument;
        if (! @$doc->loadXML($response->body(), LIBXML_NONET)) {
            throw new RuntimeException('El SRI respondió con un formato que no es XML');
        }

        return new DOMXPath($doc);
    }

    private function messages(DOMXPath $answer): string
    {
        $texts = [];
        foreach ($answer->query('//mensaje[identificador]') as $m) {
            $read = fn (string $tag) => trim(preg_replace('/\s+/', ' ', $answer->evaluate("string({$tag})", $m)));
            $texts[] = trim("{$read('identificador')}: {$read('mensaje')}. {$read('informacionAdicional')}");
        }

        return implode("\n", array_unique($texts));
    }
}
