<?php

return [
    'title_suffix' => '· menuvilla',

    '403' => [
        'title' => 'No access',
        'heading' => 'You do not have access to this page',
        'message' => 'You are not authorized to perform this action. Make sure you are signed in with the right account.',
    ],

    '404' => [
        'title' => 'Page not found',
        'heading' => 'Page not found',
        'message' => 'The page you are looking for may have been moved, deleted, or the address mistyped.',
    ],

    '419' => [
        'title' => 'Session expired',
        'heading' => 'Your session has expired',
        'message' => 'Your session was ended for your security. Please return to the login screen and try again.',
    ],

    '429' => [
        'title' => 'Too many requests',
        'heading' => 'You have sent too many requests',
        'message' => 'Please wait a moment and try again.',
    ],

    '500' => [
        'title' => 'Server error',
        'heading' => 'Something unexpected happened',
        'message' => 'We are experiencing a technical issue right now. Please try again in a few minutes.',
    ],

    '503' => [
        'title' => 'Service unavailable',
        'heading' => 'Service temporarily unavailable',
        'message' => 'We are experiencing a technical issue right now. Please try again in a few minutes.',
    ],

    'unavailable' => [
        'title' => 'Page currently unavailable',
        'heading' => 'This page is currently unavailable',
        'message' => 'The menu you are looking for is temporarily offline. Please try again later.',
    ],

    'home' => 'Back to home',
    'login' => 'Back to login',
    'platform_login' => 'Back to platform login',

    'quota' => [
        'storage_limit' => 'You have reached your plan’s storage limit. Delete an image to continue.',
        'subscription_required' => 'An active subscription plan is required for this action.',
        'limit_reached' => 'You have reached your plan’s :limit :unit limit.',
        'units' => [
            'products' => 'product',
            'categories' => 'category',
            'pages' => 'page',
            'storage_bytes' => 'storage',
        ],
    ],

    'feature' => [
        'unavailable' => 'This feature is not available in your plan (:feature).',
        'subscription_required' => 'An active subscription is required for this action.',
        'expired' => 'Your subscription has expired. Renew your plan to continue.',
        'theme_locked' => 'This theme is available from the Plus plan onwards.',
    ],

    'subscription' => [
        'already_active' => 'The tenant already has an active subscription; use replace instead of assign.',
        'no_active_assign_first' => 'No active subscription; assign a plan first.',
        'same_plan' => 'The same plan cannot be assigned again.',
        'no_active_to_extend' => 'No active subscription to extend.',
        'ends_after_current' => 'The new end date must be after the current one.',
        'ends_max_two_years' => 'The end date can be extended at most 2 years ahead.',
        'pending_confirm_extend' => 'A pending change exists; explicit confirmation is required to extend.',
        'no_active_subscription' => 'No active subscription.',
        'invalid_plan' => 'Invalid plan.',
        'invalid_plan_slug' => 'Invalid plan [:slug].',
        'passive_tenant' => 'Subscription actions cannot run on a passive business.',
        'no_pending_cancel' => 'No pending change to cancel.',
        'no_active_revoke' => 'No active subscription to revert.',
        'no_scheduled_cancel' => 'This subscription has no scheduled cancellation.',
        'no_active_cancel' => 'No active subscription to cancel.',
        'simulation_locked' => 'Period changes cannot be scheduled while simulation is off.',
        'no_active_change_cycle' => 'No active subscription; the period cannot be changed.',
        'plan_unresolvable' => 'The current plan could not be resolved.',
        'same_plan_cycle' => 'Cannot create a change for the same plan and period.',
        'cycle_only_endpoint' => 'This endpoint is only for period changes within the same plan.',
        'cancel_blocks_cycle' => 'A period-end cancellation exists; revert the cancellation before changing the period.',
        'pending_confirm_change' => 'A change is already pending; explicit confirmation is required to replace it.',
        'simulation_locked_renew' => 'Renewals cannot run while simulation is off.',
        'passive_renew' => 'A passive business’s subscription cannot be renewed; activate the business first.',
        'invalid_renew_cycle' => 'Invalid renewal period.',
        'cancel_blocks_renew' => 'A period-end cancellation exists; revert the cancellation before renewing.',
        'pending_confirm_renew' => 'A pending change exists; explicit confirmation is required to renew.',
        'subscription_unresolvable' => 'The current subscription could not be resolved.',
        'no_history_renew' => 'No subscription history to renew; activate for the first time first.',
        'history_plan_unresolvable' => 'The history plan could not be resolved.',
        'pending_confirm_admin' => 'A pending change exists; explicit confirmation is required for the admin change.',
        'cancel_confirm_admin' => 'A period-end cancellation exists; explicit confirmation is required for the admin change.',
        'passive_operation' => 'Subscription actions cannot run on a passive business.',
        'passive_change' => 'The subscription of a passive business cannot be changed.',
        'simulation_locked_upgrade' => 'Plan upgrades cannot run while simulation is off.',
        'simulation_locked_downgrade' => 'Plan changes cannot be scheduled while simulation is off.',
        'no_active_plan_downgrade' => 'No active subscription; no change can be scheduled.',
        'same_plan_downgrade' => 'A change cannot be scheduled for the same plan.',
        'downgrade_only_endpoint' => 'This endpoint is only for scheduling plan downgrades.',
        'cancel_blocks_downgrade' => 'A period-end cancellation exists; revert the cancellation before scheduling a change.',
        'already_cancel_scheduled' => 'This subscription already has a period-end cancellation scheduled.',
        'pending_confirm_cancel' => 'A pending change exists; explicit confirmation is required to cancel.',
        'no_active_first_activation' => 'No active subscription; run the first activation first.',
        'same_plan_upgrade' => 'An upgrade cannot be created for the same plan.',
        'upgrade_only_endpoint' => 'This endpoint is only for plan upgrades.',
    ],
];
