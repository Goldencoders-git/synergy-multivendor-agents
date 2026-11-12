<?php
/**
 * synergy Become A Representative Section Template.
 *
 * @since 1.0.0
 *
 * @package synergy
 */
$userId = get_current_user_id();
$status = synergy_is_user_representative($userId);
$docs = get_user_meta($userId, 'representative_docs_approve', true);
$become_rep_nonce = wp_create_nonce( 'synergy_become_representative_request' );
?>
<?php if($status == 1){ ?>
    <div id="synergy-become-representative-btn" class="synergy-representative mt-4 d-flex flex-column justify-content-between">
        <?php if(false == $docs){ ?>
        <div class="synergy left-content bg-success bg-opacity-25 rounded p-4">
            <p class="text-center"><strong><?php esc_html_e( 'Your request to Become a Representative has been sent!', 'synergy-ma-trans' ); ?></strong></p>
            <p class="text-center"><?php esc_html_e( 'please complete your request by sending your docuements', 'synergy-ma-trans' ); ?></p>
        </div>
        <div class="synergy right-content mt-1">
            <a href="<?php echo esc_url( synergy_get_page_url( 'myaccount', 'woocommerce', 'representative-documents' ) ); ?>" class="btn btn-success w-100"><?php esc_html_e( 'Send Documents', 'synergy-ma-trans' ); ?></a>
        </div>
        <?php } ?>
    </div>
<?php }else{ ?>
<div id="synergy-become-representative-btn" class="synergy-representative mt-4 d-flex flex-column justify-content-between">
    <div class="synergy left-content">
        <p><strong><?php esc_html_e( 'Become a Representative', 'synergy-ma-trans' ); ?></strong></p>
        <p><?php esc_html_e( 'Representative can sell products and get commision.', 'synergy-ma-trans' ); ?></p>
    </div>
    <div class="synergy right-content">
        <a onclick="if(confirm('<?php echo __('Are you sure?','synergy-ma-trans') ?>')) change_customer_to_representative(<?php echo $userId ?>)" href="#" class="btn btn-success change_user_btn w-100"><?php esc_html_e( 'Become a Representative', 'synergy-ma-trans' ); ?></a>
    </div>
</div>
<script>
    function change_customer_to_representative(id){
        event.preventDefault();
        let txt = jQuery('.change_user_btn').html();
        jQuery('.change_user_btn').html('<?php echo __( 'wait...', 'synergy-ma-trans' ) ?>');
        //console.log("data", data);
        jQuery.ajax({
            type: "POST",
            url: '<?PHP echo admin_url('admin-ajax.php')  ?>',
            dataType: "json",
            data: {
                action:  'change_customer_to_representative_request',
                data:    id,
                nonce:   '<?php echo esc_js( $become_rep_nonce ); ?>'
            },
            success: function(response) {
                // D5: success is only trusted when explicitly set by the
                // server (success === true) and the payload carries the
                // rendered section. Any other shape is treated as a failure.
                if (response && response.success === true && response.data && response.data.html) {
                    jQuery('.change_user_btn').html('<?php echo esc_js( __( 'Done', 'synergy-ma-trans' ) ) ?>');
                    jQuery('#synergy-become-representative-btn').html(response.data.html);
                    jQuery('.synergy-account-migration-lists').remove();
                    jQuery('.synergy-wholesale-migration-wrapper').remove();
                } else {
                    console.log(response);
                    jQuery('.change_user_btn').html(txt);
                }
            },
            error: function(e) {
                jQuery('.change_user_btn').html(txt);
                console.log(e);
            }
        });
    }
</script>
<?php } ?>

