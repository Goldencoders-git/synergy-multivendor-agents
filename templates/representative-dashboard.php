<?php
$page =  WC()->query->get_current_endpoint();

if(current_user_can('synergyAgent')){
?>

    <div class="pb-1" style="position: relative;">
        <h3 class="text-start bg-success bg-opacity-25 rounded text-dark p-3 w-100 m-0"><?php _e( 'Representative Dashboard', 'synergy-ma-trans' ); ?></h3>
        <?php
        if(!synergy_is_representative_enabled(get_current_user_id())){
    ?>
    </div>
    <div class="mb-2 pb-2">
        <main class="w-75 mx-auto border border-2 border-success bg-success bg-opacity-10 p-2">
            <h3 class="text-center p-2 text-danger"><?php echo __('Your account is not enabled!', 'synergy-ma-trans') ?></h3>
            <p class="text-center p-2 text-success"><?php echo __('please complete your request by sending your docuements', 'synergy-ma-trans') ?></p>
            <p class="text-center"><a href="<?php echo esc_url( wc_get_account_endpoint_url( 'representative-documents' ) ); ?>" class="btn btn-success btn-lg"><?php echo __('Send Documents', 'synergy-ma-trans') ?></a> </p>
            <p class="text-center p-2 text-success"><?php echo __('Or contact admin', 'synergy-ma-trans') ?></p>
        </main>
    </div>
<?php }else{ ?>
    <div class="actions mt-2 d-flex flex-row justify-content-end align-items-center">
        <a title="<?php echo __('Orders', 'synergy-ma-trans')?>" href="<?php echo wc_get_account_endpoint_url('representative-orders') ?>" class="btn btn-success text-light btn-sm me-1 mb-1">
            <?php //echo synergy_calculator_get_new_icon() ?>
            <?php _e( 'Orders', 'synergy-ma-trans' ); ?>
        </a>
        <a title="<?php echo __('Withdraw List', 'synergy-ma-trans')?>" href="<?php echo wc_get_account_endpoint_url('representative-withdraw-list') ?>" class="btn btn-success text-light btn-sm me-1 mb-1">
            <?php //echo synergy_calculator_get_new_icon() ?>
            <?php _e( 'Withdraw List', 'synergy-ma-trans' ); ?>
        </a>
    </div>

<div class="mb-2 pb-2">
    <main>

        <div class="synergy-dashboard-wrap row d-flex flex-row g-2 justify-content-between">
            <div class="row mx-0 p-0">
                <div class="col-md-6 p-2">
                    <div class="bg-success p-2 rounded d-flex flex-column justify-content-between align-items-center">
                        <p class="text-light"><?php echo __('Completed orders','synergy-ma-trans') ?></p>
                        <span class="text-light">
                            <?php echo number_format(get_customer_total_completed_order(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                        </span>
                    </div>
                </div>
                <div class="col-md-6 p-2">
                    <div class="bg-success p-2 rounded d-flex flex-column justify-content-between align-items-center">
                        <p class="text-light"><?php echo __('Orders on hold','synergy-ma-trans') ?></p>
                        <span class="text-light">
                            <?php echo number_format(get_customer_total_hold_order(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                        </span>
                    </div>
                </div>
                <div class="col-md-6 p-2">
                    <div class="bg-success p-2 rounded d-flex flex-column justify-content-between align-items-center">
                        <p class="text-light"><?php echo __('Processing orders','synergy-ma-trans') ?></p>
                        <span class="text-light">
                            <?php echo number_format(get_customer_total_processing_order(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                        </span>
                    </div>
                </div>
                <div class="col-md-6 p-2">
                    <div class="bg-success p-2 rounded d-flex flex-column justify-content-between align-items-center">
                        <p class="text-light"><?php echo __('Total commision','synergy-ma-trans') ?></p>
                        <span class="text-light">
                            <?php echo number_format(get_customer_total_commission(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                        </span>
                    </div>
                </div>
                <div class="col-md-6 p-2">
                    <div class="bg-success p-2 rounded d-flex flex-column justify-content-between align-items-center">
                        <p class="text-light"><?php echo __('Total withdraw','synergy-ma-trans') ?></p>
                        <span class="text-light">
                            <?php echo number_format(get_customer_total_withdraws(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                        </span>
                    </div>
                </div>
                <div class="col-md-6 p-2">
                    <div class="bg-success p-2 rounded d-flex flex-column justify-content-between align-items-center">
                        <p class="text-light"><?php echo __('Withdrawable remain','synergy-ma-trans') ?></p>
                        <span class="text-light">
                            <?php echo number_format(get_representative_withdrawable_remain(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                        </span>
                    </div>
                </div>
                <div class="col-md-12 p-2">
                    <div class="bg-success p-2 rounded d-flex flex-column justify-content-between align-items-center">
                        <p class="text-light"><?php echo __('Final remain','synergy-ma-trans') ?></p>
                        <span class="text-light">
                            <?php echo number_format(get_representative_remain(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>
<?php
    }
    }else{ ?>
        <p><?php echo __('You are not authorized to perform this operation.','synergy-ma-trans') ?></p>
<?php
    }
?>

