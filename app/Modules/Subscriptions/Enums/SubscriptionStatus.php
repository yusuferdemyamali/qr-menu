<?php

namespace App\Modules\Subscriptions\Enums;

/**
 * Conceptual subscription states (Faz 10.4 §4).
 *
 * Pending plan/cycle changes are NOT states: they are attributes of an
 * otherwise active subscription (subscription_scheduled_changes).
 */
enum SubscriptionStatus: string
{
    case NoSubscription = 'no_subscription';
    case Legacy = 'legacy';
    case Active = 'active';
    case CancellationScheduled = 'cancellation_scheduled';
    case Expired = 'expired';
}
