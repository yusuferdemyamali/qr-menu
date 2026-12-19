<?php

return [
    // Shared buttons
    'cancel' => 'Cancel',
    'save_changes' => 'Save changes',
    'saving' => 'Saving',
    'yes_delete' => 'Yes, delete',
    'deleting' => 'Deleting',
    'confirm' => 'Confirm',
    'continue' => 'Continue',
    'back' => 'Back',
    'retry' => 'try again',
    'edit' => 'Edit',
    'clear' => 'Clear',

    // Close / dirty-form guard (shared across many forms)
    'confirm_close' => 'You have unsaved changes. Do you want to close?',
    'unsaved_leave' => 'You have unsaved changes. Do you want to leave this page?',

    // Accessibility / shadcn sr-only strings
    'close' => 'Close',
    'more' => 'More',
    'toggle_sidebar' => 'Toggle sidebar',
    'loading' => 'Loading',
    'breadcrumb' => 'Breadcrumb',

    // Upload progress (:percent number)
    'upload_progress' => 'Uploading: :percent',

    // Forms / feedback
    'form_error_title' => 'We could not submit the form.',
    'something_wrong' => 'Something went wrong.',
    'show_password' => 'Show password',
    'hide_password' => 'Hide password',

    // Session
    'logout' => 'Log out',
    'logging_out' => 'Logging out',

    // Shared links
    'view_published_menu' => 'View published menu',
    'language_switcher' => 'Language / Dil',

    // Management layout
    'nav' => [
        'menu_label' => 'Management',
        'overview' => 'Overview',
        'menu' => 'Menu management',
        'pages' => 'Pages',
        'appearance' => 'Appearance',
        'qr' => 'QR code',
        'subscription' => 'Subscription & plan',
        'settings' => 'Business settings',
        'open_menu' => 'Open management menu',
        'brand_tagline' => 'Next-generation menu',
    ],
    'footer_brand' => 'menuvilla · Next-generation menu',

    // Platform (admin) layout
    'admin' => [
        'businesses' => 'Businesses',
        'platform_nav' => 'Platform',
        'footer_left' => 'Platform administration · menuvilla',
        'footer_right' => 'Tenant impersonation and content editing are not available in this panel.',
    ],

    // Guest layout (marketing panel copy lives in the landing.* namespace)
    'guest' => [
        'home' => 'Home',
        'eyebrow' => 'menuvilla · Next-generation menu',
        'panel_title' => 'QR Menu',
        'security_note' => 'Sign-up and sign-in follow the current security rules. Your address cannot be changed after registration.',
    ],
];
