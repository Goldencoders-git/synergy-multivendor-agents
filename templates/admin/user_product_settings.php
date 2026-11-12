<?php
/**
 * dashboard
 *
 * the readme will list any important changes.
 *
 * @see     https://docs.woocommerce.com/document/template-structure/
 * @package SWC
 * @version 3.8.0
 */

defined( 'ABSPATH' ) || exit;

if( current_user_can( 'manage_options' ) ) {

    if( isset( $_POST['product_settings_nonce'] ) && wp_verify_nonce( $_POST['product_settings_nonce'], 'product_settings_nonce') ) {


        if(isset($_POST['product_settings_nonce']) && isset($_POST['submit'])){
            $success_form_url = esc_url_raw( wp_unslash( admin_url('admin.php?page=representatives-product-settings') ) );
            $data = $_POST['synergy-product-settings'];
            //var_dump($data);wp_die();
            $item = array();
            $out = array();
            // sanitize the input
            foreach($data as $key => $val){
                foreach($val as $k => $v) {
                    $item[sanitize_key($k)] = sanitize_text_field($v);
                }
                $out[$key] = $item;
            }
            //var_dump($out);wp_die();

            update_option('representative-product-settings', $out);


            // add the admin notice
            add_action( 'admin_notices', 'synergy_success_notice' );


            // redirect the user to the appropriate page
            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg( 'status', 'success', $success_form_url )
                )
            );

            exit;
        }
    }


    // Populate the dropdown list with exising users.

    $wp_options = get_option( 'representative-product-settings' );
    $orderby = 'id';
    $order = 'asc';
    $hide_empty = false ;
    $cat_args = array(
        'orderby'    => $orderby,
        'order'      => $order,
        'hide_empty' => $hide_empty,
    );

    $product_cats = get_terms( 'product_cat', $cat_args );
    //var_dump($wp_options);
    // Build the Form
    ?>
    <h3 class="wp-heading-inline"><?php _e( 'synergy Product Settigs', 'synergy-ma-trans' ); ?></h3>
    <div id="message" class="notice notice-success is-dismissible <?php echo (isset($_GET['status']) && $_GET['status'] == 'success') ? '' : 'd-none'; ?>">
        <p><?php echo __('Your data','synergy-ma-trans') ?> <strong><?php echo __('Saved successfully!','synergy-ma-trans') ?> </strong></p>
    </div>
    <div class="container my-2 py-2 border rounded">
        <main>
            <form method="post" action="<?php //echo admin_url().'admin-post.php' ?>" class="needs-validation" id="synergy-product-settings" name="synergy-product-settings" >
                <?php wp_nonce_field( 'product_settings_nonce', 'product_settings_nonce', false, true ) ?>
                <div class="row g-5 mt-2">
                    <div class="col-md-8 mx-auto">
                        <label for="synergy-product-settings-representative" class="form-label"><?php echo __("Representative", 'user-multi-wallet') ?></label>
                        <select type="text" class="form-control text-center error-input synergy-product-settings-representative_select2_field" id="synergy-product-settings-representative" name="synergy-product-settings[representative]" required="required">
                            <option value="" selected="selected"><?php echo __('Choose Representative', 'user-multi-wallet') ?></option>
                        </select>
                        <small class="text-body-secondary"><?php echo __("Representative for this setting", 'user-multi-wallet') ?></small>
                        <div id="synergy-product-settings-representative-error" class="text-danger hide error-message"></div>
                    </div>
                    <div class="col-md-12 col-lg-12">
                    <?php foreach ( $product_cats as $k => $c ) { ?>
                        <div class="row g-3 mb-3">
                            <div class="col-sm-3">
<!--                                <label for="group" class="form-label">Group</label>-->
<!--                                <select id="synergy-product-settings_select2_field_--><?php //echo $c->term_id ?><!--" class="form-select" name="synergy-product-settings[--><?php //echo $c->term_id ?><!--][group]" required="">-->
<!--                                    --><?php //foreach ( $product_cats as $key => $cat ) { ?>
<!--                                        <option --><?php //echo $cat->term_id ==  $c->term_id ? 'selected' : '' ?><!-- value="--><?php //echo $cat->term_id ?><!--">--><?php //echo $cat->name ?><!--</option>-->
<!--                                    --><?php //} ?>
<!--                                </select>-->
                                <input type="hidden" class="form-control text-center" id="synergy-product-settings_select2_field_<?php echo $c->term_id ?>" name="synergy-product-settings[<?php echo $c->term_id ?>][group]" value="<?php echo $c->term_id ?>" />
                                <div class="d-flex justify-content-start align-items-end pt-3 pe-5">
                                    <p class="fs-6 mb-0 mt-3 ps-3"><?php echo $c->name.' ( '.$c->term_id.' )' ?></p>
                                </div>
                            </div>

                            <div class="col-sm-3">
                                <label for="synergy-product-settings_select2_field_<?php echo $c->term_id ?>" class="form-label"><?php echo __('Commision type','synergy-ma-trans') ?></label>
                                <select id="synergy-product-settings_select2_field_<?php echo $c->term_id ?>" class="form-select" name="synergy-product-settings[<?php echo $c->term_id ?>][type]" required="required">
                                        <option value="" <?php  ?>><?php echo __('Choose ...','synergy-ma-trans') ?></option>
                                        <option <?php echo (isset($wp_options[$c->term_id]['type']) && $wp_options[$c->term_id]['type'] == 1) ? 'selected' : '' ?> value="1" <?php  ?>><?php echo __('Fixed','synergy-ma-trans') ?></option>
                                        <option<?php echo (isset($wp_options[$c->term_id]['type']) && $wp_options[$c->term_id]['type'] == 2) ? 'selected' : '' ?> value="2"><?php echo __('Percent','synergy-ma-trans') ?></option>

                                </select>
                                <div class="invalid-feedback"><?php echo __('Valid type is required.','synergy-ma-trans') ?></div>
                            </div>

                            <div class="col-sm-3">
                                <label for="groups-amount-<?php echo $c->term_id ?>" class="form-label"><?php echo __('Commision amount','synergy-ma-trans') ?></label>
                                <input type="number" class="form-control text-center" min="0" id="groups-amount-<?php echo $c->term_id ?>" name="synergy-product-settings[<?php echo $c->term_id ?>][amount]" placeholder="" value="<?php echo (isset($wp_options[$c->term_id]['amount']) && is_numeric($wp_options[$c->term_id]['amount'])) ? $wp_options[$c->term_id]['amount'] : '' ?>">
                                <div class="invalid-feedback"><?php echo __('Valid amount is required.','synergy-ma-trans') ?></div>
                            </div>

                            <div class="col-sm-3">
                                <label for="groups-min-<?php echo $c->term_id ?>" class="form-label"><?php echo __('Min product sell','synergy-ma-trans') ?></label>
                                <input type="number" class="form-control text-center" min="0" id="groups-min-<?php echo $c->term_id ?>" name="synergy-product-settings[<?php echo $c->term_id ?>][min]" placeholder="" value="<?php echo (isset($wp_options[$c->term_id]['min']) && is_numeric($wp_options[$c->term_id]['min'])) ? $wp_options[$c->term_id]['min'] : '' ?>">
                                <div class="invalid-feedback"><?php echo __('Valid min sell is required.','synergy-ma-trans') ?></div>
                            </div>



                        </div>
                            <?php } ?>


                        <hr class="my-4">
                    </div>

                    <div class="col-md-12">
<!--                        <button id="submit-button" class="w-100 btn btn-success btn-lg" onclick="submit_limitation_form('<?php //echo admin_url('admin-ajax.php'); ?>//','test_resolution');" type="button">Save</button>-->
                        <button id="submit" class="w-100 btn btn-success btn-lg" name="submit" value="submit" type="submit"><?php echo __('Save','synergy-ma-trans') ?></button>
                    </div>
                </div>
            </form>
        </main>
    </div>
    <?php
}
else {
    ?>
    <div class="synergy-limitation-settings-admin">
        <p class="text-center"> <?php __("You are not authorized to perform this operation.", 'wordpress') ?> </p>
    </div>
    <?php
}
?>
