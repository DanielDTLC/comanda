<?php

namespace App\Sri;

use App\Enums\PaymentMethod;
use App\Models\Invoice;
use App\Models\Order;
use DOMDocument;
use DOMElement;
use RuntimeException;

/** Factura en XML, formato 1.1.0 del SRI. Los totales salen del pedido: no se recalcula lo que el cliente pago. */
class InvoiceXml
{
    /** Tarifa de IVA => codigo (tabla 17) */
    private const TAX_CODES = [0 => '0', 5 => '5', 12 => '2', 13 => '10', 14 => '3', 15 => '4'];

    public function build(Invoice $invoice, Order $order): string
    {
        $sri = config('services.sri');
        $taxCode = self::TAX_CODES[$order->tax_rate] ?? throw new RuntimeException("El SRI no tiene código para IVA {$order->tax_rate} %");
        $lines = $this->lines($order);
        $base = array_sum(array_column($lines, 'base'));
        $total = self::money($order->total_cents);

        $data = [
            'infoTributaria' => [
                'ambiente' => $invoice->mode === 'produccion' ? '2' : '1',
                'tipoEmision' => '1',
                'razonSocial' => $sri['legal_name'],
                'nombreComercial' => $sri['trade_name'],
                'ruc' => $sri['ruc'],
                'claveAcceso' => $invoice->access_key,
                'codDoc' => '01',
                'estab' => $invoice->establishment,
                'ptoEmi' => $invoice->emission_point,
                'secuencial' => $invoice->paddedSequential(),
                'dirMatriz' => $sri['address'],
                'contribuyenteRimpe' => $sri['rimpe'],
            ],
            'infoFactura' => [
                'fechaEmision' => $invoice->issued_at->copy()->setTimezone(config('delivery.timezone'))->format('d/m/Y'),
                'dirEstablecimiento' => $order->branch->address,
                'obligadoContabilidad' => $sri['keeps_accounting'] ? 'SI' : 'NO',
                'tipoIdentificacionComprador' => $invoice->buyer_id_type,
                'razonSocialComprador' => $invoice->buyer_name,
                'identificacionComprador' => $invoice->buyer_id,
                'direccionComprador' => $order->billing['address'] ?? null,
                'totalSinImpuestos' => self::money($base),
                'totalDescuento' => self::money($order->discount_cents),
                'totalConImpuestos' => ['totalImpuesto' => [
                    'codigo' => '2', 'codigoPorcentaje' => $taxCode, 'baseImponible' => self::money($base), 'valor' => self::money($order->tax_cents),
                ]],
                'propina' => '0.00',
                'importeTotal' => $total,
                'moneda' => 'DOLAR',
                'pagos' => ['pago' => ['formaPago' => $this->paymentCode($order), 'total' => $total]],
            ],
            'detalles' => ['detalle' => array_map(fn (array $l) => [
                'codigoPrincipal' => $l['code'],
                'descripcion' => $l['name'],
                'cantidad' => number_format($l['quantity'], 2, '.', ''),
                'precioUnitario' => self::money($l['unit']),
                'descuento' => self::money($l['discount']),
                'precioTotalSinImpuesto' => self::money($l['base']),
                'impuestos' => ['impuesto' => [
                    'codigo' => '2', 'codigoPorcentaje' => $taxCode, 'tarifa' => number_format($order->tax_rate, 2, '.', ''),
                    'baseImponible' => self::money($l['base']), 'valor' => self::money($l['tax']),
                ]],
            ], $lines)],
        ];

        $doc = new DOMDocument('1.0', 'UTF-8');
        $root = $doc->appendChild($doc->createElement('factura'));
        $root->setAttribute('id', 'comprobante');
        $root->setAttribute('version', '1.1.0');
        $this->append($root, $data);

        $info = $root->appendChild($doc->createElement('infoAdicional'));
        foreach (array_filter(['Pedido' => $order->number(), 'Email' => $invoice->buyer_email]) as $name => $value) {
            $field = $info->appendChild($doc->createElement('campoAdicional'));
            $field->setAttribute('nombre', $name);
            $field->appendChild($doc->createTextNode(self::clean($value)));
        }

        return $doc->saveXML();
    }

    /**
     * Reparte descuento e IVA entre las lineas redondeando el acumulado: cada linea queda a menos de un centavo
     * de su valor exacto y la suma coincide siempre con los totales del pedido.
     */
    private function lines(Order $order): array
    {
        $lines = [];
        $gross = $discounted = $cumulativeBase = $cumulativeTax = 0;

        foreach ($order->items as $item) {
            $gross += $item->total_cents;
            $discount = (int) round($order->discount_cents * $gross / max(1, $order->subtotal_cents)) - $discounted;
            $discounted += $discount;
            $name = $item->name.($item->options ? ' + '.implode(', ', array_column($item->options, 'name')) : '');
            $lines[] = ['code' => 'P'.$item->product_id, 'name' => $name, 'quantity' => $item->quantity, 'unit' => $item->unit_price_cents, 'discount' => $discount, 'base' => $item->total_cents - $discount];
        }
        if ($order->delivery_fee_cents > 0) {
            $lines[] = ['code' => 'ENVIO', 'name' => 'Servicio de entrega a domicilio', 'quantity' => 1, 'unit' => $order->delivery_fee_cents, 'discount' => 0, 'base' => $order->delivery_fee_cents];
        }

        foreach ($lines as &$line) {
            $cumulativeBase += $line['base'];
            $line['tax'] = (int) round($cumulativeBase * $order->tax_rate / 100) - $cumulativeTax;
            $cumulativeTax += $line['tax'];
        }

        return $lines;
    }

    /** Formas de pago (tabla 24) */
    private function paymentCode(Order $order): string
    {
        return match ($order->payment_method) {
            PaymentMethod::Cash => '01',
            PaymentMethod::Transfer => '20',
            PaymentMethod::Card => $order->payment?->card_type === 'Debit' ? '16' : '19',
        };
    }

    /** Un arreglo asociativo son hijos; una lista repite la etiqueta; null se omite. */
    private function append(DOMElement $parent, array $data): void
    {
        foreach ($data as $tag => $value) {
            foreach (is_array($value) && array_is_list($value) ? $value : [$value] as $one) {
                if ($one === null || $one === '') {
                    continue;
                }
                $node = $parent->appendChild($parent->ownerDocument->createElement($tag));
                is_array($one) ? $this->append($node, $one) : $node->appendChild($parent->ownerDocument->createTextNode(self::clean((string) $one)));
            }
        }
    }

    private static function clean(string $text): string
    {
        return mb_substr(trim(preg_replace('/[\p{C}\s]+/u', ' ', $text)), 0, 300);
    }

    private static function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
