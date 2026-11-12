<?php
defined( 'ABSPATH' ) || exit;
if( current_user_can( 'synergyAgent' ) ) {
global $wpdb;
$args = array(
    'post_type' 		=> 'rep_withdraw_type',
    'posts_per_page' 	=> -1,
    'paged' 			=> 1,
    'post_status'		=> 'publish',
    'author'		=> get_current_user_id()
);
$wp_query = new WP_Query($args);
$withdraws = $wpdb->get_results($wp_query->request);
$withdraws_count = $wpdb->num_rows;
if ( $wpdb->last_error ) {
    echo 'data error: ' . $wpdb->last_error;
}

?>
<div class="pb-3 d-flex justify-content-between align-items-center" style="position: relative;">
    <h3 class="title text-start m-0"><?php _e( 'New Withdraw Request', 'synergy-ma-trans' ); ?></h3>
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
        <a title="<?php echo __('Withdraw List', 'synergy-ma-trans')?>" href="<?php echo wc_get_account_endpoint_url('representative-withdraw-list') ?>" class="btn btn-success text-light btn-sm me-1 mb-1">
            <?php //echo synergy_calculator_get_new_icon() ?>
            <?php _e( 'Withdraw List', 'synergy-ma-trans' ); ?>
        </a>
    </div>
</div>
<div class="alert alert-success  alert-dismissible fade show <?php echo isset($_GET['result']) && $_GET['result'] == 'success' ? '' : 'd-none'; ?>" role="alert">
    <?php echo __('Withdraw request', 'synergy-ma-trans') ?> <strong><?php echo __('Saved successfully!', 'synergy-ma-trans') ?> </strong>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<div class="alert alert-danger  alert-dismissible fade show <?php echo isset($_GET['result']) && $_GET['result'] == 'error' ? '' : 'd-none'; ?>" role="alert">
    <?php echo __('Withdraw request', 'synergy-ma-trans') ?> <strong><?php echo __('has errors!', 'synergy-ma-trans') ?> </strong>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<div class="mb-2 pb-2">
    <main>
    <form method="post" action="<?php echo admin_url().'admin-post.php' ?>" style="position: relative;" class="needs-validation" id="synergy-representative-withdraw" name="synergy-representative-withdraw" >
        <input name='action' type="hidden" value='representative_withdraw_submit'>
        <?php wp_nonce_field( 'synergy_new_withdraw_request_nonce', 'synergy_new_withdraw_request_nonce', false, true ) ?>
        <div class="row bg-light bg-opacity-75 rounded mx-0 px-0">
            <div class="col-md-12 col-lg-12">
                <div class="row g-3">

                    <div class="col-sm-6 mx-auto">
                        <label class="form-label" for="synergy-representative-withdraw-amount"><?php echo __('Withdraw Amount', 'synergy-ma-trans') ?></label>
                        <input type="number" max="<?php echo get_representative_withdrawable_remain(get_current_user_id()) ?>"  class="form-control text-center" id="synergy-representative-withdraw-amount" name="synergy-representative-withdraw[amount]" placeholder="" value="" required="required">
                        <small class="text-body-secondary"><?php echo __('Maximum amount withdrawable', 'synergy-ma-trans').': '. number_format(get_representative_withdrawable_remain(get_current_user_id())). ' '. get_woocommerce_currency_symbol() ?></small>
                        <?php if(isset($_GET['results']['errors']['amount'])){ ?>
                            <ul class="error-list">
                                <?php foreach($_GET['results']['errors']['amount'] as $key => $val){ ?>
                                    <li><?php echo $val ?></li>
                                <?php } ?>
                            </ul>
                        <?php } ?>
                    </div>

                    <div class="col-12">
                        <label for="address2" class="form-label"><?php echo __('Description', 'synergy-ma-trans') ?> <span class="text-body-secondary">(<?php echo __('Optional', 'synergy-ma-trans') ?>)</span></label>
                        <textarea class="form-control" name="synergy-representative-withdraw[description]" id="description" placeholder=""></textarea>
                        <small class="text-body-secondary"><?php echo __('A short Description for this withdraw', 'synergy-ma-trans') ?></small>
                    </div>


                </div>

                <hr class="my-4">
            </div>
        </div>
        <div class="col-md-6 mx-auto">
            <hr class="my-2">
            <input id="submit-button" class="w-100 btn btn-success btn-lg" name="synergy-representative-withdraw[submit]" type="submit" value="<?php echo __('Save', 'synergy-ma-trans') ?>"/>
        </div>
    </form>
    </main>
</div>
<?php
    }
}else{
    ?>

    <p class="text-center p-4"> <?php __("You are not authorized to perform this operation.", 'wordpress') ?> </p>

<?php } ?>