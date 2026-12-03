<?php

namespace App\Sri;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Firma XAdES-BES "enveloped" con RSA-SHA1, los algoritmos que fija la ficha tecnica del SRI (secciones 6.2 y 6.8).
 * Se firman tres partes: el comprobante, el certificado y las propiedades de la firma.
 */
class XmlSigner
{
    private const DS = 'http://www.w3.org/2000/09/xmldsig#';

    private const ETSI = 'http://uri.etsi.org/01903/v1.3.2#';

    public function sign(string $xml, Certificate $certificate): string
    {
        $doc = new DOMDocument;
        $doc->loadXML($xml, LIBXML_NONET);
        $documentDigest = self::digest($doc->documentElement->C14N());

        $signature = $this->template($certificate);
        $root = $doc->documentElement->tagName;
        $doc->loadXML(preg_replace('#</'.$root.'>\s*$#', $signature."</{$root}>", $doc->saveXML()), LIBXML_NONET);

        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('ds', self::DS);
        $xpath->registerNamespace('etsi', self::ETSI);
        $node = fn (string $path) => $xpath->query($path)->item(0);

        // Cada parte se resume ya dentro del documento, porque hereda sus espacios de nombres.
        $digests = [self::digest($node('//etsi:SignedProperties')->C14N()), self::digest($node('//ds:KeyInfo')->C14N()), $documentDigest];
        foreach ($digests as $i => $digest) {
            $node('//ds:SignedInfo/ds:Reference['.($i + 1).']/ds:DigestValue')->textContent = $digest;
        }

        if (! openssl_sign($node('//ds:SignedInfo')->C14N(), $value, $certificate->key, OPENSSL_ALGO_SHA1)) {
            throw new RuntimeException('No se pudo firmar la factura: '.openssl_error_string());
        }
        $node('//ds:SignatureValue')->textContent = base64_encode($value);

        return $doc->saveXML();
    }

    private static function digest(string $data): string
    {
        return base64_encode(sha1($data, true));
    }

    private function template(Certificate $certificate): string
    {
        $info = openssl_x509_parse($certificate->pem);
        $rsa = openssl_pkey_get_details($certificate->key)['rsa'];
        $cert = preg_replace('/-----[^-]+-----|\s/', '', $certificate->pem);
        $certDigest = self::digest(base64_decode($cert));
        $issuer = htmlspecialchars($this->issuer($info['issuer']), ENT_XML1);
        $serial = $this->decimal($info['serialNumberHex']);
        [$modulus, $exponent] = [base64_encode($rsa['n']), base64_encode($rsa['e'])];
        $time = now(config('delivery.timezone'))->format('Y-m-d\TH:i:sP');
        $id = Str::lower(Str::random(10));
        [$ds, $etsi] = [self::DS, self::ETSI];
        $method = "<ds:DigestMethod Algorithm=\"{$ds}sha1\"/><ds:DigestValue/>";

        return "<ds:Signature xmlns:ds=\"{$ds}\" xmlns:etsi=\"{$etsi}\" Id=\"Signature-{$id}\">"
            ."<ds:SignedInfo Id=\"SignedInfo-{$id}\">"
            .'<ds:CanonicalizationMethod Algorithm="http://www.w3.org/TR/2001/REC-xml-c14n-20010315"/>'
            ."<ds:SignatureMethod Algorithm=\"{$ds}rsa-sha1\"/>"
            ."<ds:Reference Id=\"PropertiesRef-{$id}\" Type=\"http://uri.etsi.org/01903#SignedProperties\" URI=\"#SignedProperties-{$id}\">{$method}</ds:Reference>"
            ."<ds:Reference URI=\"#Certificate-{$id}\">{$method}</ds:Reference>"
            ."<ds:Reference Id=\"DocumentRef-{$id}\" URI=\"#comprobante\"><ds:Transforms><ds:Transform Algorithm=\"{$ds}enveloped-signature\"/></ds:Transforms>{$method}</ds:Reference>"
            .'</ds:SignedInfo>'
            ."<ds:SignatureValue Id=\"SignatureValue-{$id}\"/>"
            ."<ds:KeyInfo Id=\"Certificate-{$id}\"><ds:X509Data><ds:X509Certificate>{$cert}</ds:X509Certificate></ds:X509Data>"
            ."<ds:KeyValue><ds:RSAKeyValue><ds:Modulus>{$modulus}</ds:Modulus><ds:Exponent>{$exponent}</ds:Exponent></ds:RSAKeyValue></ds:KeyValue></ds:KeyInfo>"
            ."<ds:Object Id=\"Object-{$id}\"><etsi:QualifyingProperties Target=\"#Signature-{$id}\"><etsi:SignedProperties Id=\"SignedProperties-{$id}\">"
            ."<etsi:SignedSignatureProperties><etsi:SigningTime>{$time}</etsi:SigningTime><etsi:SigningCertificate><etsi:Cert>"
            ."<etsi:CertDigest><ds:DigestMethod Algorithm=\"{$ds}sha1\"/><ds:DigestValue>{$certDigest}</ds:DigestValue></etsi:CertDigest>"
            ."<etsi:IssuerSerial><ds:X509IssuerName>{$issuer}</ds:X509IssuerName><ds:X509SerialNumber>{$serial}</ds:X509SerialNumber></etsi:IssuerSerial>"
            .'</etsi:Cert></etsi:SigningCertificate></etsi:SignedSignatureProperties>'
            ."<etsi:SignedDataObjectProperties><etsi:DataObjectFormat ObjectReference=\"#DocumentRef-{$id}\"><etsi:Description>contenido comprobante</etsi:Description><etsi:MimeType>text/xml</etsi:MimeType></etsi:DataObjectFormat></etsi:SignedDataObjectProperties>"
            .'</etsi:SignedProperties></etsi:QualifyingProperties></ds:Object></ds:Signature>';
    }

    /** Nombre del emisor del certificado segun RFC 2253: del dato mas especifico al mas general. */
    private function issuer(array $parts): string
    {
        $names = [];
        foreach (array_reverse($parts) as $key => $value) {
            foreach (array_reverse((array) $value) as $one) {
                $names[] = $key.'='.addcslashes($one, ',+"\\<>;');
            }
        }

        return implode(',', $names);
    }

    private function decimal(string $hex): string
    {
        $number = '0';
        foreach (str_split($hex) as $digit) {
            $number = bcadd(bcmul($number, '16'), (string) hexdec($digit));
        }

        return $number;
    }
}
