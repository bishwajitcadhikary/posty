<?php

namespace App\Enums;

enum AccountType: string
{
    case Personal = 'personal';
    case Business = 'business';
    case Organization = 'organization';
}
