<?php

namespace App\Enums;

enum UserRole: string
{
    case SuperAdmin = 'super_admin';
    case Vendor = 'vendor';
    case Customer = 'customer';
}