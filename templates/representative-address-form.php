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

global $wpdb, $woocommerce;
$states = synergy_get_ir_states();
$addressInfo = get_user_meta($id, 'representative_address_info', true);
if($addressInfo == ''){
    $addressInfo = array(
        'address' => '',
        'address2' => '',
        'state' => '',
        'postalcode' => '',
        'files' => [],
    );
}
$address = $addressInfo['address'];
$address2 = $addressInfo['address2'];
$rep_state = $addressInfo['state'];
$postalCode = $addressInfo['postalcode'];
$addressFiles = $addressInfo['files'];
//    var_dump($currencys);
//    wp_die();
?>

<form method="post" action="<?php echo admin_url().'admin-post.php' ?>" onsubmit="return validateAddressForm()" class="px-1" id="synergy-representative-request" name="synergy-representative-request" enctype="multipart/form-data" novalidate="novalidate">
    <input name='action' type="hidden" value='representative_verify_address'>
    <?php wp_nonce_field( 'rep_verify_address_form_nonce', 'rep_verify_address_form_nonce', false, true ) ?>
    <input name='synergy-representative-address[id]' type="hidden" value='<?php echo $id ?>'>
    <div class="row g-5 mt-2 w-75 mx-auto">
        <div class="col-md-12 col-lg-12 mt-3">
            <div class="row g-3">
                <div class="col-md-12 my-1">
                    <div class="form-floating mb-3">
                        <input type="text" class="form-control text-start" name="synergy-representative-address[address]" id="synergy-representative-address-address" placeholder="" value="<?php echo $address ?? '' ?>">
                        <label for="synergy-representative-address-address"><?php echo __("Address", 'synergy-ma-trans') ?></label>
                    </div>
                    <div id="synergy-representative-address-address-error" class="text-danger hide error-message"></div>
                </div>

                <div class="col-md-12 my-1">
                    <div class="form-floating mb-3">
                        <input type="text" class="form-control text-start" name="synergy-representative-address[address2]" id="synergy-representative-address-address2" placeholder="" value="<?php echo $address2 ?? '' ?>">
                        <label for="synergy-representative-address-address2"><?php echo __("Address 2", 'synergy-ma-trans') ?></label>
                    </div>
                    <div id="synergy-representative-address-address2-error" class="text-danger hide error-message"></div>
                </div><div class="col-md-6 my-1">
                    <div class="form-floating">
                        <select class="form-select" aria-label="Default select" id="synergy-representative-address-state" name="synergy-representative-address[state]">
                            <option value="" <?php if($rep_state == ''){ echo 'selected="selected"';} ?>><?php echo __("Select State ...", 'synergy-ma-trans') ?></option>
                            <?php foreach($states as $state => $name){ ?>
                                <option <?php if($rep_state == $state){ echo 'selected="selected"';} ?> value="<?php echo $state ?>"><?php echo $name ?></option>
                            <?php } ?>
                        </select>
                        <label for="synergy-representative-address-state"><?php echo __("State", 'synergy-ma-trans') ?></label>
                    </div>

                    <div id="synergy-representative-address-state-error" class="text-danger hide error-message"></div>
                </div>

                <div class="col-md-6 my-1">
                    <div class="form-floating mb-3">
                        <input type="text" class="form-control text-center" name="synergy-representative-address[postalcode]" id="synergy-representative-address-postalcode" placeholder="" value="<?php echo $postalCode ?? '' ?>">
                        <label for="synergy-representative-address-postalcode"><?php echo __("Postal code", 'synergy-ma-trans') ?></label>
                    </div>

                    <div id="synergy-representative-address-postalcode-error" class="text-danger hide error-message"></div>
                </div>
                <div class="col-md-8 mx-auto mt-3">
                    <p class="text-center text-dark"><?php echo __("Verification Document for address", 'synergy-ma-trans') ?></p>
                    <?php if(isset($addressFiles) && count($addressFiles) > 0){ ?>
                        <div class="">
                            <ul class="no-list-style m-0">
                                <?php foreach ($addressFiles as $key => $file){ ?>
                                    <li class="bg-success bg-opacity-25 p-2 rounded mb-2 w-100 d-flex flex-row justify-content-between">
                                        <span><?php echo __('Uploaded file', 'synergy-ma-trans') ?> </span> :
                                        <a class="d-block text-dark text-center flex-grow-1" target="_blank" href="<?php echo $file['url'] ?>" style="direction: ltr;"><?php echo basename($file['file']) ?></a>
                                        <!-- <a href="#" onclick="deleteImage('<?php //echo $key ?>')" class="delete rounded rounded-circle bg-danger text-light px-2 m-0">x</a> -->
                                    </li>
                                <?php } ?>
                            </ul>
                        </div>
                    <?php } ?>
                    <label for="synergy-representative-address-file" class="btn btn-warning w-100 form-label">
                        <?php echo __("Choose File", 'synergy-ma-trans') ?>
                        <input accept=".jpg,.png" class="form-control d-none" name="synergy-representative-address[file]" type="file" id="synergy-representative-address-file">
                    </label>
                    <small class="w-100 text-body-secondary"><?php echo __("Proof to verfy this address", 'synergy-ma-trans') ?></small>
                    <div id="synergy-representative-address-file-error" class="text-danger hide error-message text-center"></div>
                </div>
                <hr class="my-2">
                <div class="col-md-12 d-flex flex-row justify-content-center">

                    <input id="submit-button" name="submit" class="btn bg-success btn-lg w-25" type="submit" value="<?php echo __('Save', 'synergy-ma-trans') ?>"/>
                    <button class="btn bg-success btn-lg text-light ms-2" onclick="displayForm('address');return false;" id="synergy_v_id_cancel"><?php echo __( 'Cancel', 'synergy-ma-trans' )  ?></button>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
    function validateAddressForm() {
        //event.preventDefault();
        var status = false;
        var address = jQuery('#synergy-representative-address-address').val();
        var address2 = jQuery('#synergy-representative-address-address2').val();
        var state = jQuery('#synergy-representative-address-state option:selected').val();
        var postalcode = jQuery('#synergy-representative-address-postalcode').val();
        var file_data = jQuery('#synergy-representative-address-file').val();
        var postalcodeRegExp = /^[0-9]{11}$/;
        var errors = [];

        if (address == '') {
            jQuery('#synergy-representative-address-address').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-address-address', message: '<?php echo __('This field should not be empty!', 'synergy-ma-trans') ?>'});
        } else {
            jQuery('#synergy-representative-address-address').css({"border": "1px solid #c9c9c9"});
            jQuery('#synergy-representative-address-address-error').hide();
        }

        if (state == '') {
            jQuery('#synergy-representative-address-state').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-address-state', message: '<?php echo __('This field should not be empty!', 'synergy-ma-trans') ?>'});
        } else {
            jQuery('#synergy-representative-address-state').css({"border": "1px solid #c9c9c9"});
            jQuery('#synergy-representative-address-state-error').hide();
        }

        if (postalcode == '') {
            jQuery('#synergy-representative-address-postalcode').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-address-postalcode', message: '<?php echo __('This field should not be empty!', 'synergy-ma-trans') ?>'});
        } else if(postalcodeRegExp.test(postalcode) == false){
            jQuery('#synergy-representative-address-postalcode').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-address-postalcode', message: '<?php echo __('Postal Code format is not correct!', 'synergy-ma-trans') ?>'});
        } else {
            jQuery('#synergy-representative-address-postalcode').css({"border": "1px solid #c9c9c9"});
            jQuery('#synergy-representative-address-postalcode-error').hide();
        }

        if (file_data == '') {
            jQuery('#synergy-representative-address-file').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-address-file', message: '<?php echo __('Please select a file!', 'synergy-ma-trans') ?>'});
        } else {
            jQuery('#synergy-representative-address-file').css({"border": "1px solid #c9c9c9"});
            jQuery('#synergy-representative-address-file-error').hide();
        }

        if(errors.length == 0){
            status = true;
        }else{
            errors.map((item) => {
                jQuery('#' + item.id + '-error').html(item.message).show();
            });
        }

        return status;

    }

</script>