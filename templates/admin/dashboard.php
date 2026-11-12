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
    <div class="container p-0 px-2 mt-1 mb-3 mx-auto">
        <div class="d-flex justify-content-between border border-light p-3 me-4 text-dark bg-light rounded rounded-2">
            <h1>Synergy Admin</h1>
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
    </div>
    <div id="page" class="container p-0 mt-3 mx-auto">
        <main>
            <div class="synergy-dashboard-wrap row d-flex flex-row g-2 justify-content-between">
                <div class="row mb-2">
                    <div class="col-md-6">
                        <div class="bg-success my-2 p-2 rounded d-flex flex-column justify-content-between align-items-center">
                            <p class="text-light"><?php echo __('Completed orders','synergy-ma-trans') ?></p>
                            <span class="text-light">
                                <?php echo number_format(get_customer_total_completed_order(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                            </span>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="bg-success my-2 p-2 rounded d-flex flex-column justify-content-between align-items-center">
                            <p class="text-light"><?php echo __('Orders on hold','synergy-ma-trans') ?></p>
                            <span class="text-light">
                                <?php echo number_format(get_customer_total_hold_order(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                            </span>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="bg-success my-2 p-2 rounded d-flex flex-column justify-content-between align-items-center">
                            <p class="text-light"><?php echo __('Processing orders','synergy-ma-trans') ?></p>
                            <span class="text-light">
                                <?php echo number_format(get_customer_total_processing_order(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                            </span>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="bg-success my-2 p-2 rounded d-flex flex-column justify-content-between align-items-center">
                            <p class="text-light"><?php echo __('Total commision','synergy-ma-trans') ?></p>
                            <span class="text-light">
                                <?php echo number_format(get_customer_total_commission(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                            </span>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="bg-success my-2 p-2 rounded d-flex flex-column justify-content-between align-items-center">
                            <p class="text-light"><?php echo __('Total withdraw','synergy-ma-trans') ?></p>
                            <span class="text-light">
                                <?php echo number_format(get_customer_total_withdraws(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                            </span>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="bg-success my-2 p-2 rounded d-flex flex-column justify-content-between align-items-center">
                            <p class="text-light"><?php echo __('Withdrawable remain','synergy-ma-trans') ?></p>
                            <span class="text-light">
                                <?php echo number_format(get_representative_withdrawable_remain(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                            </span>
                        </div>
                    </div>
                    <div class="col-md-12">
                        <div class="bg-success my-2 p-2 rounded d-flex flex-column justify-content-between align-items-center">
                            <p class="text-light"><?php echo __('Final remain','synergy-ma-trans') ?></p>
                            <span class="text-light">
                                <?php echo number_format(get_representative_remain(get_current_user_id())) . ' '. get_woocommerce_currency_symbol() ?>
                            </span>
                        </div>
                    </div>
                
                </div>
                <div class="row mb-2">
                    <div class="col-3">
                        <div class="card mt-0 h-100">
                            <img src="https://placehold.co/300x180" class="card-img-top" alt="Management">
                            <div class="card-body d-flex flex-column justify-content-between">
                                <h5 class="card-title">Management</h5>
                                <p class="card-text">Management</p>
                                <a href="/management" class="btn btn-success">Management</a>
                            </div>
                        </div>
                    </div>
                    <div class="col-3">
                        <div class="card mt-0 h-100">
                            <img src="https://placehold.co/300x180" class="card-img-top" alt="Freelance Management">
                            <div class="card-body d-flex flex-column justify-content-between">
                                <h5 class="card-title">Freelance Management</h5>
                                <p class="card-text">Freelance Management</p>
                                <a href="/freelance" class="btn btn-success">Freelance Management</a>
                            </div>
                        </div>
                    </div>
                    <div class="col-3">
                        <div class="card mt-0 h-100">
                            <img src="https://placehold.co/300x180" class="card-img-top" alt="Tax Management">
                            <div class="card-body d-flex flex-column justify-content-between">
                                <h5 class="card-title">Tax Management</h5>
                                <p class="card-text">System Management</p>
                                <a href="/tax" class="btn btn-success">Tax Management</a>
                            </div>
                        </div>
                    </div>
                    <div class="col-3">
                        <div class="card mt-0 h-100">
                            <img src="https://placehold.co/300x180" class="card-img-top" alt="Payment Management">
                            <div class="card-body d-flex flex-column justify-content-between">
                                <h5 class="card-title">Payment Management</h5>
                                <p class="card-text">Payment Management</p>
                                <a href="/payment" class="btn btn-success">Payment Management</a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-12">       
                        <div class="card w-100 mt-2" style="max-width: 100% !important">             
                            <h5 class="text-dark"><?php echo __('App Ideas','synergy-ma-trans') ?></h5>                     
                            <div class="card-body bg-dark text-light p-4" style="max-width: 100% !important;direction: ltr;">
                                <ol class="d-flex ps-0 pe-5 ms-0 me-5 flex-wrap rounded">          
                                    <li class="w-25 text-success">Learning Managemet</li>
                                    <li class="w-25 text-success">WooCommerce Dashboard</li>         
                                    <li class="w-25 text-success">User Access Management</li>
                                    <li class="w-25 text-success">User Commissions</li>
                                    <li class="w-25 text-success">Order Rules Management</li>
                                    <li class="w-25 text-success">Shop Management</li>
                                    <li class="w-25 text-success">Marketing Management</li>
                                    <li class="w-25 text-success">User Wallet</li>
                                    <li class="w-25 text-success">Widget Management</li>
                                    <li class="w-25 text-warning">Warehouse Management</li>
                                    <li class="w-25 text-warning">Distribution Management</li>
                                    <li class="w-25 text-warning">Resource Management</li>
                                    <li class="w-25 text-warning">Accounting Management</li>
                                    <li class="w-25 text-info">Customer Management</li>
                                    <li class="w-25 text-info">Customer R. Management</li>
                                    <li class="w-25 text-info">Social Management</li>
                                    <li class="w-25 text-danger">Exchange</li>
                                    <li class="w-25 text-danger">Swap</li>
                                    <li class="w-25 text-danger">Game</li>
                                    <li class="w-25 text-danger">Gamble</li>   
                                </ol>                                         
                            </div>
                        </div>
                    </div>
                </div>
            </div>            
        </main>
    </div> 
</div>
<div class="clear"></div>
<?php
}