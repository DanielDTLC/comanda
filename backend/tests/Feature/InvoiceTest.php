<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\InvoiceMail;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Order;
use App\Sri\AccessKey;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    private const BILLING = ['id_type' => '05', 'id_number' => '1710034065', 'name' => 'Ana & Hijos <Quito>', 'address' => 'Calle 1', 'email' => 'ana@example.com'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShop();
    }

    private function deliver(array $overrides = []): Order
    {
        $order = $this->newOrder($overrides + ['type' => 'PICKUP']);
        $admin = $this->staff(UserRole::Admin);
        foreach (['CONFIRMED', 'PREPARING', 'READY', 'DELIVERED'] as $status) {
            $this->move($order, $status, $admin)->assertOk();
        }

        return $order->refresh();
    }

    private function usePruebas(): void
    {
        // Un .p12 de verdad, con clave, como el que entrega una entidad certificadora
        $path = storage_path('framework/testing/prueba.p12');
        if (! is_file($path)) {
            $options = ['config' => resource_path('openssl.cnf'), 'private_key_bits' => 2048];
            $key = openssl_pkey_new($options);
            $cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'Prueba'], $key, $options), null, $key, 30, $options);
            @mkdir(dirname($path), 0777, true);
            openssl_pkcs12_export_to_file($cert, $path, $key, 'clave');
        }
        config(['services.sri.mode' => 'pruebas', 'services.sri.ruc' => '1790011001001', 'services.sri.certificate' => $path,
            'services.sri.certificate_password' => 'clave', 'services.sri.authorization_wait_seconds' => 0]);
    }

    private function soap(string $body): string
    {
        return "<soap:Envelope xmlns:soap=\"http://schemas.xmlsoap.org/soap/envelope/\"><soap:Body>{$body}</soap:Body></soap:Envelope>";
    }

    private function authorized(): string
    {
        return $this->soap('<r><autorizaciones><autorizacion><estado>AUTORIZADO</estado><fechaAutorizacion>2026-12-03T10:00:00-05:00</fechaAutorizacion></autorizacion></autorizaciones></r>');
    }

    public function test_delivery_issues_a_signed_invoice_that_adds_up(): void
    {
        Http::fake();
        Coupon::create(['code' => 'TRES', 'type' => 'PERCENT', 'value' => 7, 'is_active' => true]);
        $optionId = $this->product->options()->value('id');
        $order = $this->deliver(['type' => 'PICKUP', 'coupon_code' => 'TRES', 'billing' => self::BILLING, 'items' => [
            ['product_id' => $this->product->id, 'quantity' => 1], ['product_id' => $this->product->id, 'quantity' => 2, 'option_ids' => [$optionId]],
        ]]);

        $invoice = Invoice::sole();
        $this->assertSame('SIGNED', $invoice->status->value);
        $this->assertSame($this->branch->refresh()->sri_establishment.'-001-000000001', $invoice->number());
        $this->assertSame(49, strlen($invoice->access_key));
        $this->assertSame((int) $invoice->access_key[48], AccessKey::checkDigit(substr($invoice->access_key, 0, 48)));
        Http::assertNothingSent(); // en modo demo no sale nada hacia el SRI

        $xml = simplexml_load_string($invoice->xml);
        $cents = fn ($v) => (int) round((float) $v * 100);
        $sum = fn (string $path) => array_sum(array_map($cents, $xml->xpath($path)));
        $this->assertSame('Ana & Hijos <Quito>', (string) $xml->infoFactura->razonSocialComprador);
        $this->assertSame($order->total_cents, $cents($xml->infoFactura->importeTotal));
        $this->assertSame($order->tax_cents, $sum('//detalle/impuestos/impuesto/valor'));
        $this->assertSame($order->discount_cents, $sum('//detalle/descuento'));
        $this->assertSame($cents($xml->infoFactura->totalSinImpuestos), $sum('//detalle/precioTotalSinImpuesto'));
        $this->assertSame($order->total_cents, $cents($xml->infoFactura->totalSinImpuestos) + $order->tax_cents);
        $this->assertSignatureIsValid($invoice->xml);
    }

    private function assertSignatureIsValid(string $xml): void
    {
        $doc = new DOMDocument;
        $doc->loadXML($xml);
        $x = new DOMXPath($doc);
        $x->registerNamespace('ds', 'http://www.w3.org/2000/09/xmldsig#');
        $info = $x->query('//ds:SignedInfo')->item(0)->C14N();
        $cert = "-----BEGIN CERTIFICATE-----\n".chunk_split($x->evaluate('string(//ds:X509Certificate)'), 64)."-----END CERTIFICATE-----\n";
        $this->assertSame(1, openssl_verify($info, base64_decode($x->evaluate('string(//ds:SignatureValue)')), $cert, OPENSSL_ALGO_SHA1));

        $digest = $x->evaluate('string(//ds:Reference[@URI="#comprobante"]/ds:DigestValue)');
        $signature = $x->query('//ds:Signature')->item(0);
        $signature->parentNode->removeChild($signature);
        $this->assertSame(base64_encode(sha1($doc->documentElement->C14N(), true)), $digest);
    }

    public function test_numbers_are_consecutive_per_branch(): void
    {
        $this->deliver();
        $this->deliver();
        $this->assertSame([1, 2], Invoice::orderBy('id')->pluck('sequential')->all());
        $this->assertSame('9999999999999', Invoice::first()->buyer_id);
    }

    public function test_it_is_sent_and_authorized_by_the_sri(): void
    {
        $this->usePruebas();
        config(['services.notifications.channels' => ['mail']]);
        Mail::fake();
        Http::fake([
            'celcer.sri.gob.ec/*/RecepcionComprobantesOffline' => Http::response($this->soap('<r><estado>RECIBIDA</estado></r>')),
            'celcer.sri.gob.ec/*/AutorizacionComprobantesOffline' => Http::response($this->authorized()),
        ]);
        $order = $this->deliver(['billing' => self::BILLING]);

        $invoice = Invoice::sole();
        $this->assertSame('AUTHORIZED', $invoice->status->value);
        $this->assertSame('2026-12-03 15:00:00', $invoice->authorized_at->format('Y-m-d H:i:s'));
        $this->assertSignatureIsValid($invoice->xml);
        Http::assertSent(fn ($r) => str_contains($r->body(), base64_encode($invoice->xml)));
        Mail::assertSent(InvoiceMail::class, fn ($m) => $m->hasTo('ana@example.com'));

        $url = "/api/v1/orders/{$order->public_id}/invoice";
        $pdf = $this->actingAs($this->customer)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $html = (new InvoiceMail($invoice))->render();
        $this->assertStringContainsString('Ana &amp; Hijos &lt;Quito&gt;', $html);
        $this->assertStringContainsString('Sin validez tributaria', $html);
        $this->assertStringContainsString(url("/pedidos/{$order->public_id}"), $html);
        $this->get("{$url}?format=xml")->assertOk()->assertHeader('Content-Type', 'application/xml');
        $this->actingAs($this->staff(UserRole::Kitchen))->get($url)->assertForbidden();
    }

    public function test_an_outage_of_the_sri_does_not_block_delivery_and_is_retried(): void
    {
        $this->usePruebas();
        Http::fakeSequence()->push('caido', 503)
            ->push($this->soap('<r><estado>DEVUELTA</estado><mensajes><mensaje><identificador>43</identificador><mensaje>CLAVE ACCESO REGISTRADA</mensaje></mensaje></mensajes></r>'))
            ->push($this->soap('<r><numeroComprobantes>0</numeroComprobantes></r>')) // aun en proceso
            ->push($this->authorized());

        $this->assertSame('DELIVERED', $this->deliver()->status->value);
        $this->assertSame('PENDING', Invoice::sole()->status->value);
        $xml = Invoice::sole()->xml;

        $this->travel(2)->minutes();
        $this->artisan('invoices:sync')->assertSuccessful();
        $this->assertSame('RECEIVED', Invoice::sole()->status->value);

        $this->travel(2)->minutes();
        $this->artisan('invoices:sync')->assertSuccessful();
        $this->assertSame('AUTHORIZED', Invoice::sole()->status->value);
        $this->assertSame($xml, Invoice::sole()->xml); // siempre el mismo archivo
    }

    public function test_a_rejected_invoice_is_retried_by_admin_with_the_same_number(): void
    {
        $this->usePruebas();
        Http::fakeSequence()
            ->push($this->soap('<r><estado>DEVUELTA</estado><mensajes><mensaje><identificador>37</identificador><mensaje>RUC SIN AUTORIZACION</mensaje></mensaje></mensajes></r>'))
            ->push($this->soap('<r><estado>RECIBIDA</estado></r>'))->push($this->authorized());
        $this->deliver();

        $invoice = Invoice::sole();
        $this->assertSame('REJECTED', $invoice->status->value);
        $this->assertStringContainsString('37: RUC SIN AUTORIZACION', $invoice->message);

        $this->actingAs($this->staff(UserRole::Auditor))->postJson("/api/v1/admin/invoices/{$invoice->id}/retry")->assertForbidden();
        $this->actingAs($this->staff(UserRole::Admin))->postJson("/api/v1/admin/invoices/{$invoice->id}/retry")->assertOk()->assertJsonPath('data.status', 'AUTHORIZED');
        $this->assertSame($invoice->access_key, $invoice->refresh()->access_key);
        $this->getJson("/api/v1/admin/invoices?branch_id={$this->branch->id}")->assertOk()->assertJsonPath('data.0.number', $invoice->number())->assertJsonMissingPath('data.0.xml');
    }

    public function test_buyer_data_is_checked_and_required_for_large_orders(): void
    {
        $this->placeOrder(['billing' => ['id_number' => '1710034066'] + self::BILLING])->assertStatus(422)->assertJsonValidationErrors('billing.id_number');
        $this->placeOrder(['items' => [['product_id' => $this->product->id, 'quantity' => 9]]])->assertStatus(422)->assertJsonPath('code', 'BILLING_REQUIRED');
        $this->placeOrder(['items' => [['product_id' => $this->product->id, 'quantity' => 9]], 'billing' => self::BILLING])->assertCreated()->assertJsonPath('data.billing.id_number', '1710034065');
    }
}
