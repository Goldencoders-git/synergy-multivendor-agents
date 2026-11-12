<?php
defined( 'ABSPATH' ) || exit;
$withdrawId = $_GET['wid'];
$withdraw = get_post($withdrawId);
$amount = get_post_meta($withdrawId, 'representative_withdraw_amount', true);
$status = get_post_meta($withdrawId, 'representative_withdraw_status', true);
$userId = get_post_meta($withdrawId, 'representative_withdraw_user', true);
$user = get_user_by('ID', $userId);
$description = get_post_meta($withdrawId, 'representative_withdraw_description', true);
$statuses = get_withdraw_status_list();
if(current_user_can('manage_options')){
//var_dump($_GET['results']['errors']['name_en'][0]);
?>

<h3 class="wp-heading-inline my-2">
    <?php echo __( 'Edit withdraw request', 'synergy-ma-trans' ).' #'. $withdrawId . __( 'For user', 'synergy-ma-trans' ) . ' '. $user->display_name ?>
</h3>
<div class="wrap">

    <div class="alert alert-success  alert-dismissible fade show <?php echo isset($_GET['result']) && $_GET['result'] == 'success' ? '' : 'd-none'; ?>" role="alert">
        <?php echo __('Withdraw request', 'synergy-ma-trans') ?> <strong><?php echo __('Saved successfully!', 'synergy-ma-trans') ?> </strong>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    <div class="alert alert-danger  alert-dismissible fade show <?php echo isset($_GET['result']) && $_GET['result'] == 'error' ? '' : 'd-none'; ?>" role="alert">
        <?php echo __('Withdraw request', 'synergy-ma-trans') ?> <strong><?php echo __('has errors!', 'synergy-ma-trans') ?> </strong>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
</div>
<div class="container py-4">
    <form method="post" action="<?php echo admin_url().'admin-post.php' ?>" style="position: relative;" class="needs-validation" id="synergy-representative-withdraw" name="synergy-representative-withdraw" >
        <input name='action' type="hidden" value='admin_representative_withdraw_submit'>
        <?php wp_nonce_field( 'synergy_representative_withdraw_nonce', 'synergy_representative_withdraw_nonce', false, true ) ?>
        <input name='synergy-representative-withdraw[id]' type="hidden" value='<?php echo $withdrawId ?? '' ?>'>
        <div class="row bg-light bg-opacity-75 rounded mx-0 px-0">
            <div class="col-md-12 col-lg-12">
                <div class="row g-3">

                    <div class="col-sm-6 mx-auto">
                        <label class="form-label" for="synergy-representative-withdraw-amount"><?php echo __('Withdraw Amount', 'synergy-ma-trans') ?></label>
                        <p class="h5"><?php echo number_format($amount) ?> </p>
                        <input type="hidden" class="form-control text-center" id="synergy-representative-withdraw-amount" name="synergy-representative-withdraw[amount]" placeholder="" value="<?php echo $amount ?? '' ?>" required="required">
                        <?php if(isset($_GET['results']['errors']['amount'])){ ?>
                        <ul class="error-list">
                            <?php foreach($_GET['results']['errors']['amount'] as $key => $val){ ?>
                            <li><?php echo $val ?></li>
                            <?php } ?>
                        </ul>
                        <?php } ?>
                    </div>

                    <div class="col-sm-6 mx-auto">
                        <label for="withdraw-status" class="form-label"><?php echo __('Withdraw Status','synergy-ma-trans') ?></label>
                        <select class="form-control" onchange="populate_results(); return false;" id="withdraw-status" name="synergy-representative-withdraw[status]" required="required">
                            <option value=""><?php echo __('Choose Withdraw Status','synergy-ma-trans') ?> ...</option>
                            <?php foreach($statuses as $key => $val){ ?>
                                <option <?php if($status == $key){echo 'selected';} ?> value="<?php echo $key ?>"><?php echo $val ?></option>
                            <?php } ?>
                        </select>
                        <?php if(isset($_GET['results']['errors']['status'])){ ?>
                            <ul class="error-list">
                                <?php foreach($_GET['results']['errors']['status'] as $key => $val){ ?>
                                    <li><?php echo $val ?></li>
                                <?php } ?>
                            </ul>
                        <?php } ?>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-12">
                        <label for="description" class="form-label"><?php echo __('Description', 'synergy-ma-trans') ?> <span class="text-body-secondary">(<?php echo __('Optional', 'synergy-ma-trans') ?>)</span></label>
                        <textarea class="form-control" name="synergy-representative-withdraw[description]" id="description" placeholder=""><?php echo $description ?? '' ?></textarea>
                        <small class="text-body-secondary"><?php echo __('A short Description for this withdraw', 'synergy-ma-trans') ?></small>
                    </div>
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
</div>
<?php }else{ ?>
    <h3 class="wp-heading-inline">
        <?php _e( 'You are mot authorized', 'synergy-ma-trans' ) ?>
    </h3>
<?php } ?>
