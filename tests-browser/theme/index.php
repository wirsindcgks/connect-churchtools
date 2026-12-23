<?php

/**
 * Das kleinste Theme, das die Browsertests brauchen - die Installation aus
 * bin/integration-setup.sh bringt keins mit.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php
wp_body_open();

while (have_posts()) {
    the_post();
    echo '<h1>';
    the_title();
    echo '</h1>';
    the_content();
}

wp_footer();
?>
</body>
</html>
