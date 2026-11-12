<?php
/**
 * synergy Became A Representative Section Template.
 *
 * @since 1.0.0
 *
 * @package synergy
 */
?>
<div id="synergy-become-representative-btn" class="synergy-representative mt-4 d-flex flex-column justify-content-between">
    <div class="synergy left-content bg-success bg-opacity-25 rounded p-4">
        <p class="text-center"><strong>درخواست نمایندگی شما با موفقیت ارسال شد!</strong></p>
        <p class="text-center">لطفا درخواست خود را با ارسال مدارک برای تایید، تکمیل فرمایید</p>
    </div>
    <div class="synergy right-content mt-1">
        <a href="<?php echo esc_url( synergy_get_page_url( 'myaccount', 'woocommerce', 'representative-documents' ) ); ?>" class="btn btn-success w-100">شروع فرآیند تایید</a>
    </div>
</div>