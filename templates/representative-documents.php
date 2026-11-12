<?php
defined( 'ABSPATH' ) || exit;
$id = get_current_user_id();
$user = get_user_by('ID', $id);
$repPersonalVerifyStatus = get_user_meta($id, 'representative_personal_verify_status', true);
$repAddressVerifyStatus = get_user_meta($id, 'representative_address_verify_status', true);
$tab = $_GET['tab'] ?? '';
if( is_user_logged_in() ) {

    if( current_user_can( 'synergyAgent' ) ) {

?>

    <h3 class="text-start bg-success bg-opacity-25 rounded text-dark p-3 w-100 m-0 mb-3">
        <?php echo __( 'Representative Documents', 'synergy-ma-trans' ) . ' ( '. $user->display_name . ' )' ?>
    </h3>
    <div class="wrap">
        <div class="alert alert-success  alert-dismissible fade show <?php echo isset($_GET['result']) && $_GET['result'] == 'success' ? '' : 'd-none'; ?>" role="alert">
            <?php echo __('Your data', 'synergy-ma-trans') ?> <strong><?php echo __('Saved successfully!', 'synergy-ma-trans') ?> </strong>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <div class="alert alert-danger  alert-dismissible fade show <?php echo isset($_GET['result']) && $_GET['result'] == 'error' ? '' : 'd-none'; ?>" role="alert">
            <?php echo __('Your data', 'synergy-ma-trans') ?> <strong><?php echo __('has errors!', 'synergy-ma-trans') ?> </strong>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    </div>
    <div class="wrap">
        <div class="synergy-panel synergy-panel-default synergy_v_id" id="synergy_v_id">
            <div class="synergy-panel-heading"><strong><?php echo __( 'Representative Profile Verification', 'synergy-ma-trans' )  ?></strong></div>

            <div class="synergy-panel-body">
                <?php if(isset($repPersonalVerifyStatus) && $repPersonalVerifyStatus <> false){ ?>
                    <div class="alert alert-success <?php echo $repPersonalVerifyStatus == 'approved' ? '' : 'd-none'; ?>" role="alert">
                        <?php echo __('Representative Personal Verification Status', 'synergy-ma-trans') ?> : <strong><?php echo __('Verified', 'synergy-ma-trans') ?>! </strong>
                    </div>
                    <div class="alert alert-warning <?php echo $repPersonalVerifyStatus == 'submitted' ? '' : 'd-none'; ?>" role="alert">
                        <?php echo __('Representative Personal Verification Status', 'synergy-ma-trans') ?> : <strong><?php echo __('Submitted', 'synergy-ma-trans') ?>! </strong>
                    </div>
                    <div class="alert alert-danger <?php echo $repPersonalVerifyStatus == 'rejected' ? '' : 'd-none'; ?>" role="alert">
                        <?php echo __('Representative Personal Verification Status', 'synergy-ma-trans') ?> : <strong><?php echo __('Rejected', 'synergy-ma-trans') ?>! </strong>
                    </div>
                <?php } ?>

                <?php if($repPersonalVerifyStatus == false){ ?>
                    <button class="btn btn-success synergy-v-personal-btn <?php echo $tab == 'personal' ? 'd-none' : 'd-block' ?>" onclick="displayForm('personal');return false;" id="synergy_v_personal_click"><?php echo __( 'Start Verification', 'synergy-ma-trans' )  ?></button>
                <?php }else{ ?>
                    <button class="btn btn-success synergy-v-personal-btn <?php echo $tab == 'personal' ? 'd-none' : 'd-block' ?>" onclick="displayForm('personal');return false;" id="synergy_v_personal_click"><?php echo __( 'Edit Verification', 'synergy-ma-trans' )  ?></button>
                <?php } ?>

                <div class="synergy_v_personal_box <?php echo $tab == 'personal' ? '' : 'd-none' ?>">
                    <?php include SYNERGY_REPRESENTATIVE_VIEWS . '/representative-personal-form.php'?>
                </div>
            </div>
        </div>

        <div class="synergy-panel synergy-panel-default">
            <div class="synergy-panel-heading"><strong><?php echo __( 'Representative Address Verification', 'synergy-ma-trans' ) ?></strong></div>
            <div class="synergy-panel-body">
                <?php if(isset($repAddressVerifyStatus) && $repAddressVerifyStatus <> false){ ?>
                    <div class="alert alert-success <?php echo $repAddressVerifyStatus == 'approved' ? '' : 'd-none'; ?>" role="alert">
                        <?php echo __('Representative Address Verification Status', 'synergy-ma-trans') ?> : <strong><?php echo __('Verified', 'synergy-ma-trans') ?>! </strong>
                    </div>
                    <div class="alert alert-warning <?php echo $repAddressVerifyStatus == 'submitted' ? '' : 'd-none'; ?>" role="alert">
                        <?php echo __('Representative Address Verification Status', 'synergy-ma-trans') ?> : <strong><?php echo __('Submitted', 'synergy-ma-trans') ?>! </strong>
                    </div>
                    <div class="alert alert-danger <?php echo $repAddressVerifyStatus == 'rejected' ? '' : 'd-none'; ?>" role="alert">
                        <?php echo __('Representative Address Verification Status', 'synergy-ma-trans') ?> : <strong><?php echo __('Rejected', 'synergy-ma-trans') ?>! </strong>
                    </div>
                <?php } ?>
                <?php if($repPersonalVerifyStatus == false){ ?>
                    <button class="btn btn-success synergy-v-address-btn <?php echo $tab == 'address' ? 'd-none' : 'd-block' ?>" onclick="displayForm('address');return false;" id="synergy_v_address_click"><?php echo __( 'Start Verification', 'synergy-ma-trans' )  ?></button>
                <?php }else{ ?>
                    <button class="btn btn-success synergy-v-address-btn <?php echo $tab == 'address' ? 'd-none' : 'd-block' ?>" onclick="displayForm('address');return false;" id="synergy_v_address_click"><?php echo __( 'Edit Verification', 'synergy-ma-trans' )  ?></button>
                <?php } ?>
                <div class="synergy_v_address_box <?php echo $tab == 'address' ? '' : 'd-none' ?>">
                    <?php include SYNERGY_REPRESENTATIVE_VIEWS . '/representative-address-form.php'?>
                </div>
            </div>
        </div>

        <script>
            function displayForm(type){
                jQuery('.synergy-v-' + type + '-btn').toggleClass('d-none', 1000, "easeOutSine");
                jQuery('.synergy_v_' + type + '_box').toggleClass('d-none', 1000, "easeOutSine");
            }
        </script>
    </div>
    <?php }else{ ?>
        <h3 class="text-center bg-success bg-opacity-75 text-light rounded p-3 w-100 m-0 mt-1 mb-2">
            <?php _e( 'You are mot authorized', 'synergy-ma-trans' ) ?>
        </h3>
    <?php } ?>
<?php
}else{
    wp_safe_redirect(
        esc_url_raw(wc_get_page_permalink('myaccount'))
    );
}
