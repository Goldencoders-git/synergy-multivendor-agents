<?php
if( current_user_can( 'synergyAgent' ) ) {
global $wpdb;
$orderby = 'name';
$order = 'asc';
$hide_empty = false ;
$duration_args = array(
    'orderby'    => $orderby,
    'order'      => $order,
    'hide_empty' => $hide_empty,
);

// Build the Form
$args_active = array(
    'post_type' 		=> 'rep_withdraw_type',
    'posts_per_page' 	=> -1,
    'paged' 			=> 1,
    'post_status'		=> 'publish',
    'author'		=> get_current_user_id(),
    'meta_query' => array(
        array(
            'representative_withdraw_status'    => array(
                'key' => 'representative_withdraw_status',
                'type'    => 'NUMBER',
                'compare' => '<=',
                'value' => 2
            )
        )
    ),
    'orderby' => array(
        'post_date' => 'DESC'
    )
);
$wp_query = new WP_Query($args_active);
$withdraws = $wpdb->get_results($wp_query->request);
$withdraws_count = $wpdb->num_rows;
if ( $wpdb->last_error ) {
    echo 'data error: ' . $wpdb->last_error;
}

$my_withdraws_columns = apply_filters(
    'synergy_my_account_my_orders_columns',
    array(
        'withdraw-number'  => esc_html__( 'Number', 'synergy-ma-trans' ),
        'withdraw-date'    => esc_html__( 'Date', 'synergy-ma-trans' ),
        'withdraw-status'  => esc_html__( 'Status', 'synergy-ma-trans' ),
        'withdraw-amount'   => esc_html__( 'Amount', 'synergy-ma-trans' ),
        'withdraw-desc'   => esc_html__( 'Description', 'synergy-ma-trans' ),
        'withdraw-actions' => '&nbsp;',
    )
);
$tarikh = getTarikh();
?>
<div class="pb-3 d-flex justify-content-between align-items-center" style="position: relative;">
    <h3 class="title text-start m-0"><?php _e( 'Withdraw Request List', 'synergy-ma-trans' ); ?></h3>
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
        <a title="<?php echo __('Withdraw Request', 'synergy-ma-trans')?>" href="<?php echo wc_get_account_endpoint_url('representative-withdraw-new') ?>" class="btn btn-success text-light btn-sm me-1 mb-1">
            <?php //echo synergy_calculator_get_new_icon() ?>
            <?php _e( 'Withdraw Request', 'synergy-ma-trans' ); ?>
        </a>
        <a title="<?php echo __('Archive', 'synergy-ma-trans')?>" href="<?php echo wc_get_account_endpoint_url('representative-withdraw-archive') ?>" class="btn btn-success text-light btn-sm me-1 mb-1">
            <?php //echo synergy_calculator_get_new_icon() ?>
            <?php _e( 'Archive', 'synergy-ma-trans' ); ?>
        </a>

    </div>
</div>

<div class="mb-2 pb-2">
    <main>
<div class="alert alert-success  alert-dismissible fade show <?php echo isset($_GET['result']) && $_GET['result'] == 'success' ? '' : 'd-none'; ?>" role="alert">
    <?php echo __('Withdraw request', 'synergy-ma-trans') ?> <strong><?php echo __('Done successfully!', 'synergy-ma-trans') ?> </strong>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
    <?php if ( $withdraws_count > 0 ) : ?>

        <table class="shop_table shop_table_responsive my_account_orders">

            <thead>
            <tr>
                <?php foreach ( $my_withdraws_columns as $column_id => $column_name ) : ?>
                    <th class="<?php echo esc_attr( $column_id ); ?>"><span class="nobr"><?php echo esc_html( $column_name ); ?></span></th>
                <?php endforeach; ?>
            </tr>
            </thead>

            <tbody>
            <?php
            foreach ( $withdraws as $withdraw ) :
                $number = $withdraw->ID;
                $date = $withdraw->post_date;
                $status = get_post_meta($withdraw->ID, 'representative_withdraw_status', true);
                $amount = get_post_meta($withdraw->ID, 'representative_withdraw_amount', true);
                $desc = get_post_meta($withdraw->ID, 'representative_withdraw_description', true);

                ?>
                <tr class="order">
                    <?php foreach ( $my_withdraws_columns as $column_id => $column_name ) : ?>
                        <td class="<?php echo esc_attr( $column_id ); ?>" data-title="<?php echo esc_attr( $column_name ); ?>">

                            <?php if ( 'withdraw-number' === $column_id ) : ?>
                                <a href="#">
                                    <?php echo _x( '#', 'hash before withdraw number', 'synergy-ma-trans' ) . $number // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                </a>

                            <?php elseif ( 'withdraw-date' === $column_id ) : ?>
                                <time datetime="<?php echo esc_attr( $date ); ?>"><?php echo $tarikh->tarikhshamsi('M d, Y', $date ); ?></time>

                            <?php elseif ( 'withdraw-status' === $column_id ) : ?>
                                <?php echo get_withdraw_status($status); ?>

                            <?php elseif ( 'withdraw-amount' === $column_id ) : ?>
                                <?php  echo number_format($amount).' '.get_woocommerce_currency_symbol() ?>

                            <?php elseif ( 'withdraw-desc' === $column_id ) : ?>
                                <?php  echo $desc ?>

                            <?php elseif ( 'withdraw-actions' === $column_id ) : ?>
                                <?php if($status == 1): ?>
                                <form method="post" action="<?php echo admin_url().'admin-post.php' ?>" name="synergy-representative-withdraw-delete">
                                <input name='action' type="hidden" value='representative_withdraw_delete'>
                                <input name='synergy-representative-withdraw-delete[id]' type="hidden" value='<?php echo $withdraw->ID ?>'>
                                <?php wp_nonce_field( 'synergy_representative_withdraw_nonce', 'synergy_representative_withdraw_nonce', false, true ) ?>
                                    <button type="submit" class="btn btn-sm btn-danger p-2" ><?php echo __('Delete','synergy-ma-trans') ?></button>
                                </form>
                                <?php endif; ?>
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