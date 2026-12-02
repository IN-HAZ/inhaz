<?php

namespace App\Enums;

enum ComplaintStatus: string
{
    case Open = 'open';
    case UnderInvestigation = 'under_investigation';
    case Resolved = 'resolved';
    case Dismissed = 'dismissed';
}
