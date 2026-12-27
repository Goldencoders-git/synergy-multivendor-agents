<?php
defined( 'ABSPATH' ) || exit;

if(current_user_can('manage_options')){

?>
<style>
    #wpcontent{
        margin: 0 140px 0 0;
        background: #212529 !important;
    }
</style>
<div class="w-100 h-100 bg-dark p-0 m-0">
    <div class="container mt-1 mx-auto">
        <div class="d-flex justify-content-between border border-light p-1 mb-1 text-dark bg-light rounded rounded-2">
            <h2 class="ms-2">Synergy Admin</h2>
            <div class="actions d-flex flex-row justify-content-end align-items-center align-items-center">
                <a title="<?php echo __('Orders', 'synergy-ma-trans')?>" href="<?php echo admin_url().'admin.php?page=representatives' ?>" class="btn btn-success text-light btn-sm me-1 mb-1">
                    <?php //echo synergy_calculator_get_new_icon() ?>
                    <?php _e( 'Representatives', 'synergy-ma-trans' ); ?>
                </a>
                <a title="<?php echo __('Withdraw List', 'synergy-ma-trans')?>" href="<?php echo admin_url().'admin.php?page=representatives-verifications' ?>" class="btn btn-success text-light btn-sm me-1 mb-1">
                    <?php //echo synergy_calculator_get_new_icon() ?>
                    <?php _e( 'Verifications', 'synergy-ma-trans' ); ?>
                </a>
            </div>
        </div> 
        <div class="synergy-dashboard-wrap row d-flex justify-content-between">
            <div class="col-md-6">
                <div class="bg-success my-1 p-2 rounded d-flex flex-column justify-content-between align-items-center">
                    <p class="text-light"><?php echo __('Completed orders','synergy-ma-trans') ?></p>
                    <span class="text-light">
                        <?php echo number_format(get_customer_total_completed_order(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                    </span>
                </div>
            </div>
            <div class="col-md-6">
                <div class="bg-success my-1 p-2 rounded d-flex flex-column justify-content-between align-items-center">
                    <p class="text-light"><?php echo __('Orders on hold','synergy-ma-trans') ?></p>
                    <span class="text-light">
                        <?php echo number_format(get_customer_total_hold_order(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                    </span>
                </div>
            </div>
            <div class="col-md-6">
                <div class="bg-success my-1 p-2 rounded d-flex flex-column justify-content-between align-items-center">
                    <p class="text-light"><?php echo __('Processing orders','synergy-ma-trans') ?></p>
                    <span class="text-light">
                        <?php echo number_format(get_customer_total_processing_order(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                    </span>
                </div>
            </div>
            <div class="col-md-6">
                <div class="bg-success my-1 p-2 rounded d-flex flex-column justify-content-between align-items-center">
                    <p class="text-light"><?php echo __('Total commision','synergy-ma-trans') ?></p>
                    <span class="text-light">
                        <?php echo number_format(get_customer_total_commission(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                    </span>
                </div>
            </div>
            <div class="col-md-6">
                <div class="bg-success my-1 p-2 rounded d-flex flex-column justify-content-between align-items-center">
                    <p class="text-light"><?php echo __('Total withdraw','synergy-ma-trans') ?></p>
                    <span class="text-light">
                        <?php echo number_format(get_customer_total_withdraws(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                    </span>
                </div>
            </div>
            <div class="col-md-6">
                <div class="bg-success my-1 p-2 rounded d-flex flex-column justify-content-between align-items-center">
                    <p class="text-light"><?php echo __('Withdrawable remain','synergy-ma-trans') ?></p>
                    <span class="text-light">
                        <?php echo number_format(get_representative_withdrawable_remain(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                    </span>
                </div>
            </div>
            <div class="col-md-12">
                <div class="bg-success mt-1 mb-2 p-2 rounded d-flex flex-column justify-content-between align-items-center">
                    <p class="text-light"><?php echo __('Final remain','synergy-ma-trans') ?></p>
                    <span class="text-light">
                        <?php echo number_format(get_representative_remain(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                    </span>
                </div>
            </div>
        </div>  
    </div> 
</div>
<div class="clear"></div>
<?php
}