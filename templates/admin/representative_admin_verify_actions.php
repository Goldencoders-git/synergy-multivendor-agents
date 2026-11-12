<?php if ( $status === 'submitted' ) { ?>
    <span class="edit"><a onclick="changeVerifyStatus(this,'<?php echo $id ?>','<?php echo $type ?>','approved')" href="#" class="synergy-rep-<?php echo $type ?>-action" data-type="id" data-status="approved"><?php esc_html_e( 'Approve', 'synergy-ma-trans' ); ?></a> | </span>
    <span class="edit"><a onclick="changeVerifyStatus(this,'<?php echo $id ?>','<?php echo $type ?>','rejected')" href="#" class="synergy-rep-<?php echo $type ?>-action" data-type="id" data-status="rejected"><?php esc_html_e( 'Reject', 'synergy-ma-trans' ); ?></a></span>

<?php } elseif ( $status === 'approved' ) { ?>
    <span class="edit"><a onclick="changeVerifyStatus(this,'<?php echo $id ?>','<?php echo $type ?>','rejected')" href="#" class="synergy-rep-<?php echo $type ?>-action" data-type="id" data-status="disapproved"><?php esc_html_e( 'Reject', 'synergy-ma-trans' ); ?></a> </span>

<?php } elseif ( $status === 'rejected' ) { ?>
    <span class="edit"><a onclick="changeVerifyStatus(this,'<?php echo $id ?>','<?php echo $type ?>','approved')" href="#" class="synergy-rep-<?php echo $type ?>-action" data-type="id" data-status="approved"><?php esc_html_e( 'Approve', 'synergy-ma-trans' ); ?></a> </span>

<?php } ?>