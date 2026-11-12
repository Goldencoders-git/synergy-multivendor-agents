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
use SWC\SWCLimitationManager;

if( current_user_can( 'manage_options' ) ) {

    if( isset( $_POST['represetative_settings_nonce'] ) && wp_verify_nonce( $_POST['represetative_settings_nonce'], 'represetative_settings_nonce') ) {
        if(isset($_POST['represetative-settings']) && isset($_POST['submit'])){
            $success_form_url = esc_url_raw( wp_unslash( admin_url('admin.php?page=represetative-settings') ) );
            $data = $_POST['represetative-settings'];
            $item = array();
            $out = array();
            //var_dump($data);wp_die();
            foreach($data as $key => $val){
                foreach($val as $k => $v) {
                    $item[sanitize_key($k)] = sanitize_text_field($v);
                }
                $out[$key] = $item;
            }

            //var_dump($out);wp_die();
            update_option('represetative_settings', $out);        // do the processing

            // add the admin notice

            add_action( 'admin_notices', 'synergy_success_notice' );

            //var_dump($data);wp_die('here');

            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg( 'status', 'success', $success_form_url )
                )
            );
            exit();

        }
    }

    $sm = new SWCLimitationManager();
    $settings = $sm->get_all_settings();
    // Populate the dropdown list with exising users.

    $wp_options = get_option( 'awcp_settings' );
    // Generate a custom nonce value.
    $awcp_nonce = wp_create_nonce( 'awcp_settings_form_nonce' );

    // Build the Form
    ?>

    <div id="message" class="notice notice-success is-dismissible <?php echo $_GET['status'] == 'success' ? '' : 'd-none'; ?>">
        <p><?php echo __('Your data','synergy-ma-trans') ?> <strong><?php echo __('Saved successfully!','synergy-ma-trans') ?> </strong></p>
    </div>
    <div class="container my-2 py-2 border rounded">
        <main>
            <div class="py-3 text-center">
                <h2 class="title text-start"><?php _e( 'synergy Settings', 'synergy-ma-trans' ); ?></h2>
            </div>
            <a href="<?php echo admin_url().'admin.php?page=synergy-rules-list' ?>" class="floatL btn btn-secondary btn-lg"><?php echo __('LIST','synergy-ma-trans') ?></a>
            <form method="post" class="needs-validation" id="synergy-settings" name="synergy-settings">
                <?php wp_nonce_field( 'awcp_settings_form_nonce', 'awcp_nonce', false, true ) ?>
                <div class="row g-5 mt-2">
                    <div class="col-md-12 col-lg-8 mx-auto">

                        <div class="row g-3">

                            <?php foreach($settings as $key => $setting){ ?>
                            <div class="col-sm-6">

                                <input type="hidden" class="form-control" id="settings-name-<?php echo $setting['id'] ?>" name="synergy-settings[<?php echo $setting['id'] ?>][title]" placeholder="" value="<?php echo $setting['title'] ?>" required="required">
                                <div class="d-flex justify-content-start align-items-end pt-3 ps-5">
                                    <p class="fs-5 mb-0 mt-3 ps-5"><?php echo $setting['title'] ?></p>
                                </div>
                            </div>

                            <div class="col-sm-6">
                                <label for="settings-value-<?php echo $setting['id'] ?>" class="form-label"><?php echo __('Value','synergy-ma-trans') ?></label>
                                <?php if($setting['type'] == 'select'){ ?>
                                <select class="form-control" id="settings-value-<?php echo $key ?>" name="synergy-settings[<?php echo $setting['id'] ?>][value]">
                                    <?php foreach($setting['items'] as $key => $val){ ?>
                                    <option <?php echo $wp_options[$setting['id']]['value'] == $key ? 'selected' : '' ?> value="<?php echo $key ?>"><?php echo $val ?></option>
                                    <?php } ?>
                                </select>
                                <?php }else{ ?>
                                <input type="text" class="form-control text-center" id="settings-value-<?php echo $key ?>" name="synergy-settings[<?php echo $setting['id'] ?>][value]" placeholder="" value="<?php echo $wp_options[$setting['id']]['value'] ? $wp_options[$setting['id']]['value'] : $setting['default'] ?>" required="required">
                                <?php } ?>
                                <div class="invalid-feedback">
                                    <?php echo __('Valid value is required.','synergy-ma-trans') ?>
                                </div>
                            </div>
                            <?php } ?>


                        </div>

                        <hr class="my-4">
                    </div>

                    <div class="col-md-12">

                        <button id="submit" class="w-100 btn btn-success btn-lg" type="submit" name="submit"><?php echo __('Save','synergy-ma-trans') ?></button>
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
