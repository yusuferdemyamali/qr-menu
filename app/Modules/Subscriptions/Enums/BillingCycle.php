<?php

namespace App\Modules\Subscriptions\Enums;

/**
 * Billing cadence. Monthly and yearly variants of the same package carry
 * identical features and limits — only the price and the period length differ.
 */
enum BillingCycle: string
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';
}
