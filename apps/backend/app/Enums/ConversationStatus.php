<?php

namespace App\Enums;

enum ConversationStatus: string
{
    case Open = 'OPEN';
    case SalesOwned = 'SALES_OWNED';
    case Closed = 'CLOSED';
}
