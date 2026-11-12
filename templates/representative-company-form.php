<?php
/**
 * dashboard
 *
 * the readme will list any important changes.
 *
 * @see     https://docs.woocommerce.com/document/template-structure/
 * @package UMW
 * @version 3.8.0
 */

defined( 'ABSPATH' ) || exit;

global $wpdb;

$id = get_current_user_id();
$user = get_user_by('ID', $id);
//    var_dump($currencys);
//    wp_die();
    ?>

<form method="post" action="#" class="px-1" id="synergy-ma-trans-transaction" name="synergy-ma-trans-transaction" enctype="multipart/form-data">
    <input name='action' type="hidden" value='transaction_submit'>

    <?php wp_nonce_field( 'spp_save_transaction_form_nonce', 'spp_nonce', false, true ) ?>
    <input name='synergy-ma-trans-transaction[id]' type="hidden" value='<?php echo $id ?>'>
    <?php if($user){ ?>
        <input name='synergy-ma-trans-transaction[user-id]' type="hidden" value='<?php echo $user->ID ?>'>
    <?php } ?>
    <div class="row g-5 mt-2 w-100 mx-auto">
        <div class="col-md-12 col-lg-12 mt-3">
            <div class="row g-3">

                <div class="col-md-6 mx-auto">
                    <label for="description" class="form-label"><?php echo __('Company Documents', 'synergy-ma-trans') ?> <span class="text-body-secondary">(<?php echo __('Optional', 'synergy-ma-trans') ?>)</span></label>
                    <input accept=".jpg,.png,.zip,.pdf" class="form-control form-control-lg border border-success" name="synergy-representative-request[company-card]" type="file" id="formFile">
                    <div id="synergy-ma-trans-transaction-customer-error" class="text-danger hide error-message"></div>
                </div>

                <hr class="my-2">
                <div class="col-md-12 d-flex flex-row justify-content-center">
                    <input id="submit-button" name="submit" class="btn bg-success btn-lg w-25" type="submit" value="<?php echo __('Save', 'synergy-ma-trans') ?>"/>
                    <button class="btn bg-success btn-lg text-light ms-2" onclick="displayForm('company');return false;" id="synergy_v_id_cancel"><?php echo __( 'Cancel', 'synergy-ma-trans' )  ?></button>
                </div>
            </div>
        </div>
    </div>
</form>