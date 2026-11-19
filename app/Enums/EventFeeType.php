<?php

namespace App\Enums;

enum EventFeeType: string
{
    case Member = 'member';
    case Guest = 'guest';
    case Extra = 'extra';
}
