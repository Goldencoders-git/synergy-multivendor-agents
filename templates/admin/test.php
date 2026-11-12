<?php
defined( 'ABSPATH' ) || exit;

if(current_user_can('manage_options')){

?>

<div id="root" class="bg-[#c8cfdd] dark:bg-[#0e111f]">
    <div style="display: flex;justify-content: center;align-items: center;height: 100vh;background: #0e111f;">
        <img src="<?php echo SYNERGY_REPRESENTATIVE_ASSETS . '/images/loader15.gif' ?>" />
    </div>
</div> 

<?php
}