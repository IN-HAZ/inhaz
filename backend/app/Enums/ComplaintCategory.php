<?php

namespace App\Enums;

enum ComplaintCategory: string
{
    case Damage = 'damage';
    case Delay = 'delay';
    case Unprofessional = 'unprofessional';
    case PaymentIssue = 'payment_issue';
    case Other = 'other';
}
