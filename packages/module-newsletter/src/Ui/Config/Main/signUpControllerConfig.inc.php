<?php

/**
 * The default sign-up form and its thank-you page stand in the WEBSITE's layout (ADR-064 addendum
 * 2026-12-19, view-layer.md LAYOUT-MODULE-001): its skeleton, header, footer, stylesheets and scripts, the
 * project's own ones where it overrides them. Without module-frontend the pages answer 404.
 */
return [
    'layoutModule' => 'frontend',
];
