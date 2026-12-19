<?php

return [
    'menu_kicker' => 'Menu',
    'page_kicker' => 'Page',
    'preview_banner' => 'Showing a sample menu for preview.',
    'branding_mark' => 'made with menuvilla',
    'logo_alt' => ':name logo',

    'nav_categories' => 'Categories',
    'nav_pages' => 'Pages',
    'nav_home' => 'Menu',

    'empty_title' => 'The menu is not ready yet',
    'empty_text' => 'This business will publish its menu soon. Please check back later.',
    'products_count' => ':count products',

    'detail_aria' => 'Open details for :name',
    'soldout' => 'Sold out',
    'calories' => 'Calories',
    'ingredients' => 'Ingredients',
    'allergens' => 'Allergens',
    'status_label' => 'Status',
    'dialog_close' => 'Close',
    'no_image' => 'No image',

    'default_page_title' => 'Page',

    // React appearance page copy (i18n Phase 01, frontend lane). Dotted
    // keys by design: the page calls t('group.key') inside
    // useTranslation('themes'); :param placeholders match the params the
    // page passes (e.g. color.option_title receives {label, value, native}).
    'header' => [
        'eyebrow' => 'Management',
        'title' => 'Appearance',
        'description' => 'Pick your theme and adjust its color and font. The preview updates instantly; save to publish.',
    ],
    'head_title' => 'Appearance',
    'open_menu' => 'Open menu',
    'preview' => [
        'title' => 'Live preview',
        'description' => 'This is the real menu page; the published menu does not change until you save.',
        'hide' => 'Hide',
        'show' => 'Show',
        'width_label' => 'Preview width',
        'phone' => 'Phone',
        'wide' => 'Wide',
        'hint' => 'Phone is the narrow view, Wide is the panel width.',
        'loading' => 'Loading preview',
        'frame_title' => 'Preview of the selected appearance',
    ],
    'theme' => [
        'title' => 'Theme',
        'description' => 'Ready-made themes show the same content in different layouts. Tap a card to select.',
        'legend' => 'Theme',
        'locked' => 'Locked',
        'live' => 'Live',
        'locked_note' => 'On Plus and Premium plans.',
    ],
    'color' => [
        'title' => 'Accent color',
        'selected' => 'Selected: :color (:value)',
        'basic_note' => 'Using the basic color. Advanced colors are on Plus and Premium plans.',
        'group_label' => 'Accent color',
        'option_title' => ':label (:value):native',
        'native_suffix' => ' — Theme default',
        'native_short' => ' • Theme',
    ],
    'font' => [
        'title' => 'Font',
        'label' => 'Font',
        'theme_default' => ' (The theme’s font)',
        'sample' => 'Sample: tea, coffee and dessert — 135.00 ₺',
        'help' => 'The theme font uses the selected design’s heading and body typefaces.',
        'locked_title' => 'Using the theme font',
        'locked_note' => 'Custom fonts are on Plus and Premium plans.',
    ],
    'branding' => [
        'title' => 'Branding mark',
        'hide' => 'Hide the menuvilla mark',
        'help' => 'When selected, the menuvilla mark is hidden on the published menu.',
    ],
    'unsaved_leave' => 'You have unsaved appearance changes. Do you want to leave this page?',
    'use_defaults' => 'Use theme defaults (:color)',
    'unsaved_note' => 'You have unsaved changes. The preview shows the current selection; save to publish.',
    'locked_note' => 'The selected theme is locked in your plan; you can still review the preview. Saving is disabled for this theme.',
    'save' => 'Save appearance',

    'switcher' => [
        'label' => 'Language',
    ],
];
