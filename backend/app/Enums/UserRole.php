<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'ADMIN';
    case Cashier = 'CASHIER';
    case Kitchen = 'KITCHEN';
    case Driver = 'DRIVER';
    case Auditor = 'AUDITOR';
    case Customer = 'CUSTOMER';

    /** Roles que trabajan en una sucursal concreta. */
    public function isBranchStaff(): bool
    {
        return in_array($this, [self::Cashier, self::Kitchen, self::Driver], true);
    }
}
