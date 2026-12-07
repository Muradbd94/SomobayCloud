<?php

namespace App\Enums;

enum AccountAccessAction: string
{
    case Suspend = 'suspend';
    case Reactivate = 'reactivate';
    case Recover = 'recover';
}
