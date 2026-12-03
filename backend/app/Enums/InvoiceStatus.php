<?php

namespace App\Enums;

enum InvoiceStatus: string
{
    case Pending = 'PENDING';       // falta firmar o enviar
    case Signed = 'SIGNED';         // modo demo: firmada y no enviada
    case Received = 'RECEIVED';     // el SRI la recibio y la esta procesando
    case Authorized = 'AUTHORIZED';
    case Rejected = 'REJECTED';     // requiere corregir y reintentar
}
