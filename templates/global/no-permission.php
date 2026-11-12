<?php
/**
 *  Adanfarm Dashboard Template
 *
 *  Adanfarm Main Dashboard template for Fron-end
 *
 * @since   2.4
 *
 * @package adanfarm
 */
?>

<?php do_action( 'adanfarm_dashboard_wrap_start' ); ?>

<div class="adanfarm-dashboard-wrap">
    <?php

    /**
     *  Adding adanfarm_dashboard_content_before hook
     *
     * @hooked get_dashboard_side_navigation
     *
     * @since  2.4
     */
    do_action( 'adanfarm_dashboard_content_before' );
    ?>

    <div class="adanfarm-dashboard-content">

        <?php

        /**
         *  Adding adanfarm_dashboard_content_before hook
         *
         * @hooked show_seller_dashboard_notice
         *
         * @since  2.4
         */
        do_action( 'adanfarm_dashboard_content_inside_before' );
        ?>

        <article class="dashboard-content-area">

            <?php

            /**
             *  Loading no permission error template
             *
             * @since  2.4
             */
            adanfarm_get_template_part(
                'global/adanfarm-error', '', [
                    'deleted' => false,
                    'message' => __( 'You have no permission to view this page', 'adanfarm-mv' ),
                ]
            );
            ?>

        </article><!-- .dashboard-content-area -->

        <?php

        /**
         *  Adding adanfarm_dashboard_content_inside_after hook
         *
         * @since 2.4
         */
        do_action( 'adanfarm_dashboard_content_inside_after' );
        ?>


    </div><!-- .adanfarm-dashboard-content -->

    <?php

    /**
     *  Adding adanfarm_dashboard_content_after hook
     *
     * @since 2.4
     */
    do_action( 'adanfarm_dashboard_content_after' );
    ?>

</div><!-- .adanfarm-dashboard-wrap -->

<?php do_action( 'adanfarm_dashboard_wrap_end' ); ?>
