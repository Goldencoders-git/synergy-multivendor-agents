<?php
defined( 'ABSPATH' ) || exit;
$userId = $_GET['uid'];
$user = get_user_by('ID', $userId);
$description = get_post_meta($userId, 'representative_withdraw_description', true);

if(current_user_can('manage_options')){
//var_dump($_GET['results']['errors']['name_en'][0]);
?>

<h3 class="wp-heading-inline my-2">
    <?php echo __( 'Representative Request Data', 'synergy-ma-trans' ) . ' ('. $user->display_name . ' )' ?>
</h3>
    <div class="container py-4">

        <div class="row bg-light bg-opacity-75 rounded mx-0 px-0">
            <div class="col-md-12 col-lg-12">
                <div class="row">
                    <div class="col-12 mx-auto">
                        Data
                    </div>
                </div>

            </div>

            <hr class="my-4">
        </div>
    </div>
<?php }else{ ?>
    <h3 class="wp-heading-inline">
        <?php _e( 'You are mot authorized', 'synergy-ma-trans' ) ?>
    </h3>
<?php } ?>
