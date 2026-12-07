<?php

namespace App\Modules\Subscriptions\Enums;

/**
 * Commercial subscription packages (Faz 10.1).
 *
 * Exactly three packages exist. The keys are stable identifiers: they appear
 * in plan slugs ({key}-{cycle}) and must never be renamed while stored plans
 * or subscriptions reference them.
 */
enum PlanKey: string
{
    case Standard = 'standard';
    case Plus = 'plus';
    case Premium = 'premium';
}
