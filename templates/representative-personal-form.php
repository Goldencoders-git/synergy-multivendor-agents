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

$firstname = get_user_meta($id, 'first_name', true);
$lastname = get_user_meta($id, 'last_name', true);
$personalInfo = get_user_meta($id, 'representative_personal_info', true);
// var_dump($personalInfo);wp_die();
if($personalInfo == ''){
    $personalInfo = array(
        'firstname' => '',
        'lastname' => '',
        'tel' => '',
        'mobile' => '',
        'email' => '',
        'nationalcode' => '',
        'bank' => '',
        'shaba' => '',
        'description' => '',
        'type' => '',
        'files' => array()
    );
}
$tel = $personalInfo['tel'];
$mobile = $personalInfo['mobile'];
$email = $personalInfo['email'];
$nationalCode = $personalInfo['nationalcode'];
$bank = $personalInfo['bank'];
$shaba = $personalInfo['shaba'];
$description = $personalInfo['description'];
$type = $personalInfo['type'];
$personalfiles = $personalInfo['files'];
//    var_dump($type);
//    wp_die();
    ?>

<form method="post" action="<?php echo admin_url('admin-post.php'); ?>" onsubmit="return validatePersonalForm()" class="px-1" id="synergy-representative-personal" name="synergy-representative-personal" enctype="multipart/form-data" novalidate="novalidate">
    <input name='action' type="hidden" value='representative_verify_personal'>
    <?php wp_nonce_field( 'rep_verify_personal_form_nonce', 'rep_verify_personal_form_nonce', false, true ) ?>
    <input name='synergy-representative-personal[id]' type="hidden" value='<?php echo $id ?>'>
    <div class="row g-5 mt-2 w-100 mx-auto">
        <div class="col-md-12 col-lg-12 mt-3">
            <div class="row g-3">

                <div class="col-md-6 mb-2">
                    <div class="form-floating mb-1">
                        <input type="text" class="form-control text-center" id="synergy-representative-personal-firstname" name="synergy-representative-personal[firstname]" placeholder="" value="<?php echo $firstname ?? '' ?>">
                        <label for="synergy-representative-personal-firstname" class="form-label"><?php echo __("First Name", 'synergy-ma-trans') ?></label>
                    </div>
                    <div id="synergy-representative-personal-firstname-error" class="text-danger ms-1 hide error-message"></div>
                </div>

                <div class="col-md-6 mb-2">
                    <div class="form-floating mb-1">
                        <input type="text" class="form-control text-center" name="synergy-representative-personal[lastname]" id="synergy-representative-personal-lastname" placeholder="" value="<?php echo $lastname ?? '' ?>">
                        <label for="synergy-representative-personal-lastname"><?php echo __("Last Name", 'synergy-ma-trans') ?></label>
                    </div>
                    <div id="synergy-representative-personal-lastname-error" class="text-danger hide error-message"></div>
                </div>

                <div class="col-md-6 mb-2">
                    <div class="form-floating mb-1">
                        <input type="text" class="form-control text-center" id="synergy-representative-personal-tel" name="synergy-representative-personal[tel]" placeholder="" value="<?php echo $tel ?? '' ?>">
                        <label for="synergy-representative-personal-tel" class="form-label"><?php echo __("Tel", 'synergy-ma-trans') ?></label>
                    </div>
                    <div id="synergy-representative-personal-tel-error" class="text-danger ms-1 hide error-message"></div>
                </div>

                <div class="col-md-6 mb-2">
                    <div class="form-floating mb-1">
                        <input type="text" class="form-control text-center" name="synergy-representative-personal[mobile]" id="synergy-representative-personal-mobile" placeholder="" value="<?php echo $mobile ?? '' ?>">
                        <label for="synergy-representative-personal-mobile"><?php echo __("Mobile", 'synergy-ma-trans') ?></label>
                    </div>
                    <div id="synergy-representative-personal-mobile-error" class="text-danger hide error-message"></div>
                </div>

                <div class="col-md-6 mb-2">
                    <div class="form-floating mb-1">
                        <input type="text" class="form-control text-center" name="synergy-representative-personal[nationalcode]" id="synergy-representative-personal-nationalcode" placeholder="" value="<?php echo $nationalCode ?? '' ?>">
                        <label for="synergy-representative-personal-nationalcode"><?php echo __("National Code", 'synergy-ma-trans') ?></label>
                    </div>
                    <div id="synergy-representative-personal-nationalcode-error" class="text-danger hide error-message"></div>
                </div>

                <div class="col-md-6 mb-2">
                    <div class="form-floating mb-1">
                        <input type="email" class="form-control text-center" name="synergy-representative-personal[email]" id="synergy-representative-personal-email" placeholder="" value="<?php echo $email ?? '' ?>">
                        <label for="synergy-representative-personal-email"><?php echo __("Email address", 'synergy-ma-trans') ?></label>
                    </div>
                    <div id="synergy-representative-personal-email-error" class="text-danger hide error-message"></div>
                </div>
                <div class="col-md-6 mb-2">
                    <div class="form-floating mb-1">
                        <input type="text" class="form-control text-center" name="synergy-representative-personal[bank]" id="synergy-representative-personal-bank" placeholder="" value="<?php echo $bank ?? '' ?>">
                        <label for="synergy-representative-personal-bank"><?php echo __("Bank Name", 'synergy-ma-trans') ?></label>
                    </div>
                    <div id="synergy-representative-personal-bank-error" class="text-danger hide error-message"></div>
                </div>

                <div class="col-md-6 mb-2">
                    <div class="form-floating mb-1">
                        <input type="text" class="form-control text-center" name="synergy-representative-personal[shaba]" id="synergy-representative-personal-shaba" placeholder="" value="<?php echo $shaba ?? '' ?>">
                        <label for="synergy-representative-personal-shaba"><?php echo __("Shaba", 'synergy-ma-trans') ?></label>
                    </div>
                    <div id="synergy-representative-personal-shaba-error" class="text-danger hide error-message"></div>
                </div>

                <div class="col-md-12">
                    <label for="synergy-representative-personal-user-description" class="form-label"><?php echo __("Description", 'synergy-ma-trans') ?> <span class="text-body-secondary">(<?php echo __('Optional', 'synergy-ma-trans') ?>)</span></label>
                    <textarea rows="5" class="form-control error-input bg-success bg-opacity-10"  name="synergy-representative-personal[description]" id="synergy-representative-personal-user-description" placeholder=""><?php echo $description ?? '' ?></textarea>
                    <small class="w-100 text-body-secondary"><?php echo __("A short description about yourself", 'synergy-ma-trans') ?></small>
                    <div id="synergy-representative-personal-description-error" class="text-danger hide error-message"></div>
                </div>

                <div class="col-md-8 mx-auto">
                    <p class="text-center text-dark"><?php echo __("Verification type and Document", 'synergy-ma-trans') ?></p>
                    <?php if(count($personalfiles) > 0){ ?>
                        <div class="files-container w-100">
                            <ul class="no-list-style m-0">
                                <?php foreach ($personalfiles as $key => $file){ ?>
                                    <li class="bg-success bg-opacity-25 p-2 rounded mb-2 w-100 d-flex flex-row justify-content-between">
                                        <span><?php echo __('Uploaded file', 'synergy-ma-trans') ?> </span> :
                                        <a class="d-block text-dark text-center flex-grow-1" target="_blank" href="<?php echo $file['url'] ?>" style="direction: ltr;"><?php echo basename($file['file']) ?></a>
                                        <!-- <a href="#" onclick="deleteImage('<?php //echo $key ?>')" class="delete rounded rounded-circle bg-danger text-light px-2 m-0">x</a> -->
                                    </li>
                                <?php } ?>
                            </ul>
                        </div>
                    <?php } ?>
                    <div class="btn-group d-flex flex-row justify-content-between align-items-center" id="synergy-representative-personal-type">
                        <div class="form-check border border-secondary rounded flex-grow-1 me-1 ps-0">

                            <input <?php echo $type <> '' && $type == 'nationalcard' ? 'checked="checked"' : ''; ?> class="btn-check mt-2" value="nationalcard" type="radio" autocomplete="off" name="synergy-representative-personal[type]" id="synergy-representative-personal-type-send1" required="required" />
                            <label class="btn btn-outline-warning text-dark w-100" for="synergy-representative-personal-type-send1">
                                <?php echo __("Natinal Card", 'synergy-ma-trans') ?>
                            </label>
                        </div>
                        <div class="form-check border border-secondary rounded flex-grow-1 me-1 ps-0">
                            <input <?php echo $type <> '' && $type == 'passport' ? 'checked="checked"' : ''; ?> class="btn-check mt-2" value="passport" type="radio" autocomplete="off" name="synergy-representative-personal[type]" id="synergy-representative-personal-type-recieve1" required="required" />
                            <label class="btn btn-outline-warning text-dark w-100" for="synergy-representative-personal-type-recieve1">
                                <?php echo __("Passport", 'synergy-ma-trans') ?>
                            </label>
                        </div>
                        <div class="form-check border border-secondary rounded flex-grow-1 ps-0">
                            <input <?php echo $type <> '' && $type == 'drivinglicence' ? 'checked="checked"' : ''; ?> class="btn-check mt-2" value="drivinglicence" type="radio" autocomplete="off" name="synergy-representative-personal[type]" id="synergy-representative-personal-type-recieve2" required="required" />
                            <label class="btn btn-outline-warning text-dark w-100" for="synergy-representative-personal-type-recieve2">
                                <?php echo __("Driving licence", 'synergy-ma-trans') ?>
                            </label>
                        </div>

                    </div>
                    <div id="synergy-representative-personal-type-error" class="text-danger hide error-message text-center mt-3"></div>

                    <label for="synergy-representative-personal-file" class="btn btn-warning w-100 form-label">
                        <?php echo __("Choose File", 'synergy-ma-trans') ?>
                        <input accept=".jpg,.png" class="form-control d-none" name="synergy-representative-personal[file]" type="file" id="synergy-representative-personal-file">
                    </label>
                    <div id="synergy-representative-personal-file-error" class="text-danger hide error-message text-center"></div>

                </div>

                <hr class="my-2">

                <div class="col-md-12 d-flex flex-row justify-content-center">
                    <input id="submit-personal-button" name="submit" class="btn bg-success btn-lg w-25" type="submit" value="<?php echo __('Save', 'synergy-ma-trans') ?>"/>
                    <button  class="btn bg-success btn-lg text-light ms-2"  onclick="displayForm('personal');return false;" id="synergy_v_id_cancel"><?php echo __( 'Cancel', 'synergy-ma-trans' )  ?></button>
                </div>
            </div>
        </div>
    </div>
</form>
<script>
    function validatePersonalForm() {
        //event.preventDefault();
        var status = false;
        var firstname = jQuery('#synergy-representative-personal-firstname').val();
        var lastname = jQuery('#synergy-representative-personal-lastname').val();
        var tel = jQuery('#synergy-representative-personal-tel').val();
        var mobile = jQuery('#synergy-representative-personal-mobile').val();
        var nationalcode = jQuery('#synergy-representative-personal-nationalcode').val();
        var email = jQuery('#synergy-representative-personal-email').val();
        var bank = jQuery('#synergy-representative-personal-bank').val();
        var shaba = jQuery('#synergy-representative-personal-shaba').val();
        var file_data = jQuery('#synergy-representative-personal-file').val();
        var file_type = jQuery('input[name="synergy-representative-personal[type]"]:checked').length > 0
        var phoneRegExp = /^0[0-9]{2,}[0-9]{8}$/;
        var mobileRegExp = /^09(0[1-2]|1[0-9]|3[0-9]|2[0-1])-?[0-9]{3}-?[0-9]{4}$/;
        var emailRegExp = /^[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,4}$/i;
        var nationalcodeRegExp = /^[0-9]{10}$/;
        //var shabaRegExp = /^(?:IR)(?=.{24}$)[0-9]*$/;
        var shabaRegExp = /^[0-9]{10}$/;
        var errors = [];
        console.log(phoneRegExp.test(tel));
        if (firstname == '') {
            jQuery('#synergy-representative-personal-firstname').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-personal-firstname', message: '<?php echo __('This field should not be empty!', 'synergy-ma-trans') ?>' });
        } else {
            jQuery('#synergy-representative-personal-firstname').css({"border": "1px solid #c9c9c9"});
            jQuery('#synergy-representative-personal-firstname-error').hide();
        }

        if (lastname == '') {
            jQuery('#synergy-representative-personal-lastname').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-personal-lastname', message: '<?php echo __('This field should not be empty!', 'synergy-ma-trans') ?>'});
        } else {
            jQuery('#synergy-representative-personal-lastname').css({"border": "1px solid #c9c9c9"});
            jQuery('#synergy-representative-personal-lastname-error').hide();
        }

        if (tel == '') {
            jQuery('#synergy-representative-personal-tel').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-personal-tel', message: '<?php echo __('This field should not be empty!', 'synergy-ma-trans') ?>'});
        } else if(phoneRegExp.test(tel) == false){
            jQuery('#synergy-representative-personal-tel').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-personal-tel', message: '<?php echo __('Tel format is not correct!', 'synergy-ma-trans') ?>'});
        }else {
            jQuery('#synergy-representative-personal-tel').css({"border": "1px solid #c9c9c9"});
            jQuery('#synergy-representative-personal-tel-error').hide();
        }

        if (mobile == '') {
            jQuery('#synergy-representative-personal-mobile').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-personal-mobile', message: '<?php echo __('This field should not be empty!', 'synergy-ma-trans') ?>'});
        } else if(mobileRegExp.test(mobile) == false){
            jQuery('#synergy-representative-personal-mobile').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-personal-mobile', message: '<?php echo __('Mobile format is not correct!', 'synergy-ma-trans') ?>'});
        } else {
            jQuery('#synergy-representative-personal-mobile').css({"border": "1px solid #c9c9c9"});
            jQuery('#synergy-representative-personal-mobile-error').hide();
        }

        if (nationalcode == '') {
            jQuery('#synergy-representative-personal-nationalcode').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-personal-nationalcode', message: '<?php echo __('This field should not be empty!', 'synergy-ma-trans') ?>'});
        } else if(nationalcodeRegExp.test(nationalcode) == false){
            jQuery('#synergy-representative-personal-nationalcode').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-personal-nationalcode', message: '<?php echo __('National Code format is not correct!', 'synergy-ma-trans') ?>'});
        } else {
            jQuery('#synergy-representative-personal-nationalcode').css({"border": "1px solid #c9c9c9"});
            jQuery('#synergy-representative-personal-nationalcode-error').hide();
        }

        if (email == '') {
            jQuery('#synergy-representative-personal-email').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-personal-email', message: '<?php echo __('This field should not be empty!', 'synergy-ma-trans') ?>'});
        } else if(emailRegExp.test(email) == false){
            jQuery('#synergy-representative-personal-email').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-personal-email', message: '<?php echo __('Email format is not correct!', 'synergy-ma-trans') ?>'});
        }else {
            jQuery('#synergy-representative-personal-email').css({"border": "1px solid #c9c9c9"});
            jQuery('#synergy-representative-personal-email-error').hide();
        }

        if (bank == '') {
            jQuery('#synergy-representative-personal-bank').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-personal-bank', message: '<?php echo __('This field should not be empty!', 'synergy-ma-trans') ?>'});
        } else {
            jQuery('#synergy-representative-personal-bank').css({"border": "1px solid #c9c9c9"});
            jQuery('#synergy-representative-personal-bank-error').hide();
        }

        if (shaba == '') {
            jQuery('#synergy-representative-personal-shaba').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-personal-shaba', message: '<?php echo __('This field should not be empty!', 'synergy-ma-trans') ?>'});
        } else if(shabaRegExp.test(shaba) == false){
            jQuery('#synergy-representative-personal-shaba').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-personal-shaba', message: '<?php echo __('Shaba format is not correct!', 'synergy-ma-trans') ?>'});
        } else {
            jQuery('#synergy-representative-personal-shaba').css({"border": "1px solid #c9c9c9"});
            jQuery('#synergy-representative-personal-shaba-error').hide();
        }

        if (file_data == '') {
            jQuery('#synergy-representative-personal-file').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-personal-file', message: '<?php echo __('Please select a file!', 'synergy-ma-trans') ?>'});
        } else {
            jQuery('#synergy-representative-personal-file').css({"border": "1px solid #c9c9c9"});
            jQuery('#synergy-representative-personal-file-error').hide();
        }

        if (file_type == false) {
            jQuery('#synergy-representative-personal-file').css({"border": "1px solid red"});
            errors.push({id: 'synergy-representative-personal-type', message: '<?php echo __('Please choose your file type!', 'synergy-ma-trans') ?>'});
        } else {
            jQuery('#synergy-representative-personal-file').css({"border": "1px solid #c9c9c9"});
            jQuery('#synergy-representative-personal-type-error').hide();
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