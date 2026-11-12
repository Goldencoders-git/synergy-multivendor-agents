<?php
$home_url     = home_url();
$active_class = ' class="active"'
?>

<div class="adanfarm-dash-sidebar offcanvas-lg offcanvas-start" id="offcanvasResponsive" aria-labelledby="offcanvasResponsiveLabel">
    <div class="offcanvas-header">
        <h5 class="offcanvas-title" id="offcanvasResponsiveLabel"><?php echo __('Adanfarm Dashboard Sections', 'adanfarm-mv') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#offcanvasResponsive" aria-label="Close"></button>
    </div>

    <div class="offcanvas-body">
    <?php
    global $allowedposttags;

    // These are required for the hamburger menu.
    if ( is_array( $allowedposttags ) ) {
        $allowedposttags['input'] = [ // phpcs:ignore
            'id'      => [],
            'type'    => [],
            'checked' => [],
        ];
    }

    echo wp_kses( adanfarm_dashboard_nav( $active_menu ), $allowedposttags );
    ?>
    </div>
</div>
