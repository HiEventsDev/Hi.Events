<?php

declare(strict_types=1);

namespace HiEvents\DomainObjects\Enums;

enum FeatureTip: string
{
    case WAITLIST = 'WAITLIST';
    case CHECK_IN_LIST = 'CHECK_IN_LIST';
    case REMINDER_MESSAGE = 'REMINDER_MESSAGE';
    case TICKET_RESALE = 'TICKET_RESALE';
    case AUDIENCE = 'AUDIENCE';
    case EMBED = 'EMBED';
    case AFFILIATES = 'AFFILIATES';
    case HIDDEN_TICKETS = 'HIDDEN_TICKETS';
    case SEQUENTIAL_TIERS = 'SEQUENTIAL_TIERS';
    case ADDONS = 'ADDONS';
}
