<?php

namespace App\Sri;

use Illuminate\Support\Facades\File;
use OpenSSLAsymmetricKey;
use RuntimeException;

/** Certificado de firma: el .p12 del negocio o, en modo demo, uno propio sin validez legal. */
class Certificate
{
    public function __construct(public readonly string $pem, public readonly OpenSSLAsymmetricKey $key) {}

    public static function load(string $mode): self
    {
        return $mode === 'demo' ? self::demo() : self::fromP12((string) config('services.sri.certificate'), (string) config('services.sri.certificate_password'));
    }

    private static function fromP12(string $path, string $password): self
    {
        if (! is_file($path)) {
            throw new RuntimeException('Falta el certificado de firma: configura SRI_CERTIFICADO con la ruta del archivo .p12');
        }
        if (! openssl_pkcs12_read(file_get_contents($path), $bundle, $password)) {
            throw new RuntimeException('No se pudo abrir el certificado .p12: la clave es incorrecta o usa un cifrado antiguo (ver docs/04-INTEGRACIONES.md)');
        }
        $info = openssl_x509_parse($bundle['cert']);
        if ($info['validTo_time_t'] < time()) {
            throw new RuntimeException('El certificado de firma caducó el '.date('d/m/Y', $info['validTo_time_t']));
        }

        return new self($bundle['cert'], openssl_pkey_get_private($bundle['pkey']));
    }

    private static function demo(): self
    {
        $path = storage_path('app/private/sri-demo.pem');
        if (! is_file($path)) {
            $options = ['config' => resource_path('openssl.cnf'), 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];
            $key = openssl_pkey_new($options) ?: throw new RuntimeException('No se pudo crear el certificado de demostración: '.openssl_error_string());
            $csr = openssl_csr_new(['commonName' => 'Certificado de demostracion sin validez', 'organizationName' => 'Comanda', 'countryName' => 'EC'], $key, $options);
            openssl_x509_export(openssl_csr_sign($csr, null, $key, 3650, $options, random_int(1, PHP_INT_MAX)), $cert);
            openssl_pkey_export($key, $private, null, $options);

            File::ensureDirectoryExists(dirname($path));
            File::replace($path, $cert.$private); // reemplazo atomico: otro proceso nunca lee un archivo a medias
        }
        $pem = file_get_contents($path);
        openssl_x509_export($pem, $cert);

        return new self($cert, openssl_pkey_get_private($pem));
    }
}
