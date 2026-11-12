<?php
if( current_user_can( 'read' ) ) {
//global $wpdb;
//$orderby = 'name';
//$order = 'asc';
//$hide_empty = false ;
//$duration_args = array(
//    'orderby'    => $orderby,
//    'order'      => $order,
//    'hide_empty' => $hide_empty,
//);
//
//// Build the Form
//$args = array(
//    'post_type' 		=> 'duration_type',
//    'posts_per_page' 	=> -1,
//    'paged' 			=> 1,
//    'post_status'		=> 'publish',
//    'author'		=> get_current_user_id(),
//    'meta_query' => array(
//        'relation'    => 'AND',
//        array(
//            'relation'    => 'AND',
//            'duration_name'    => array(
//                'key' => 'duration_name',
//                'type'    => 'STRING',
//                'compare' => 'EXISTS'
//            ),
//            'duration_breed'   => array(
//                'key'     => 'duration_breed',
//                'type'    => 'STRING',
//                'compare' => 'EXISTS'
//            ),
//        ),
//        array(
//            'duration_status'    => array(
//                'key' => 'duration_status',
//                'compare' => 'EXISTS'
//            ),
//        )
//    ),
//    'meta_key' => 'duration_description',
//    'orderby' => array(
//        'duration_start_date' => 'DESC',
//        'duration_breed' => 'ASC',
//    )
//);
//$wp_query = new WP_Query($args);
//$durations = $wpdb->get_results($wp_query->request);
//$durations_count = $wpdb->num_rows;
//if ( $wpdb->last_error ) {
//    echo 'data error: ' . $wpdb->last_error;
//}

$my_orders_columns = apply_filters(
    'woocommerce_my_account_my_orders_columns',
    array(
        'order-number'  => esc_html__( 'Order', 'synergy-ma-trans' ),
        'order-date'    => esc_html__( 'Date', 'synergy-ma-trans' ),
        'order-status'  => esc_html__( 'Status', 'synergy-ma-trans' ),
        'order-total'   => esc_html__( 'Total', 'synergy-ma-trans' ),
        'order-commission'   => esc_html__( 'Commision', 'synergy-ma-trans' ),
        //'order-actions' => '&nbsp;',
    )
);
$order_count = 100;
$customer_orders = get_posts(
    apply_filters(
        'woocommerce_my_account_my_orders_query',
        array(
            'numberposts' => $order_count,
            'meta_key'    => '_customer_user',
            'meta_value'  => get_current_user_id(),
            'post_type'   => wc_get_order_types( 'view-orders' ),
            'post_status' => array_keys( wc_get_order_statuses() ),
        )
    )
);
$tarikh = getTarikh();

?>

<div class="pb-3 d-flex justify-content-between align-items-center" style="position: relative;">
    <h3 class="title text-start m-0"><?php _e( 'Orders', 'synergy-ma-trans' ); ?></h3>
    <?php
    if(!synergy_is_representative_enabled(get_current_user_id())){
        ?>
        </div>
        <div class="mb-2 pb-2">
            <main>
                <p class="text-center border p-5 text-danger"><?php echo __('Your account is not enabled. please contact admin!', 'synergy-ma-trans') ?></p>
            </main>
        </div>
    <?php }else{ ?>
    <div class="actions">
            <a title="<?php echo __('Representative Dashboard', 'synergy-ma-trans')?>" href="<?php echo wc_get_account_endpoint_url('representative') ?>" class="btn btn-success text-light btn-sm me-1 mb-1">
                <?php //echo synergy_calculator_get_list_icon() ?>
                <?php _e( 'Representative Dashboard', 'synergy-ma-trans' ); ?>
            </a>
    </div>
</div>

<div class="mb-2 pb-2">
    <main>
        <?php if ( $customer_orders ) : ?>
        <table class="shop_table shop_table_responsive my_account_orders">

            <thead>
            <tr>
                <?php foreach ( $my_orders_columns as $column_id => $column_name ) : ?>
                    <th class="<?php echo esc_attr( $column_id ); ?>"><span class="nobr"><?php echo esc_html( $column_name ); ?></span></th>
                <?php endforeach; ?>
            </tr>
            </thead>

            <tbody>
            <?php
            foreach ( $customer_orders as $customer_order ) :
                $order      = wc_get_order( $customer_order ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
                $item_count = $order->get_item_count();
                ?>
                <tr class="order">
                    <?php foreach ( $my_orders_columns as $column_id => $column_name ) : ?>
                        <td class="<?php echo esc_attr( $column_id ); ?>" data-title="<?php echo esc_attr( $column_name ); ?>">
                            <?php if ( has_action( 'woocommerce_my_account_my_orders_column_' . $column_id ) ) : ?>
                                <?php do_action( 'woocommerce_my_account_my_orders_column_' . $column_id, $order ); ?>

                            <?php elseif ( 'order-number' === $column_id ) : ?>
                                <a href="<?php echo esc_url( $order->get_view_order_url() ); ?>">
                                    <?php echo _x( '#', 'hash before order number', 'woocommerce' ) . $order->get_order_number(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                </a>

                            <?php elseif ( 'order-date' === $column_id ) : ?>
                                <time datetime="<?php echo esc_attr( $order->get_date_created()->date( 'c' ) ); ?>"><?php echo $tarikh->tarikhshamsi('M d, Y', $order->get_date_created() ); ?></time>

                            <?php elseif ( 'order-status' === $column_id ) : ?>
                                <?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?>

                            <?php elseif ( 'order-total' === $column_id ) : ?>
                                <?php
                                /* translators: 1: formatted order total 2: total order items */
                                printf( _n( '%1$s for %2$s item', '%1$s for %2$s items', $item_count, 'woocommerce' ), $order->get_formatted_order_total(), $item_count ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                ?>

                            <?php elseif ( 'order-commission' === $column_id ) : ?>
                                <?php echo esc_html( number_format(get_customer_order_commission( $order->get_id() )) . ' ' . get_woocommerce_currency_symbol() ); ?>

                            <?php elseif ( 'order-actions' === $column_id ) : ?>
                                <?php
                                $actions = wc_get_account_orders_actions( $order );

                                if ( ! empty( $actions ) ) {
                                    foreach ( $actions as $key => $action ) { // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
                                        echo '<a href="' . esc_url( $action['url'] ) . '" class="button ' . sanitize_html_class( $key ) . '">' . esc_html( $action['name'] ) . '</a>';
                                    }
                                }
                                ?>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php else : ?>
        <p class="text-center border p-5 text-danger"><?php echo __('No item to show', 'synergy-ma-trans') ?></p>
    <?php endif; ?>
    </main>
</div>
    <?php
    }
    }else{
        ?>

        <p class="text-center p-4"> <?php __("You are not authorized to perform this operation.", 'wordpress') ?> </p>

    <?php } ?>