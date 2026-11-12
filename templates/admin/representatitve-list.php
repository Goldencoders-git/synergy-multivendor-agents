<?php
defined( 'ABSPATH' ) || exit;

//$name = get_post_meta($rule->ID, 'limitation_name', true);
//$type = get_post_meta($rule->ID, 'limitation_type', true);
//$status = get_post_meta($rule->ID, 'limitation_status', true);
//$order = get_post_meta($rule->ID, 'limitation_order', true);
//$group = get_post_meta($rule->ID, 'limitation_group', true);
//$conditions = get_post_meta($rule->ID, 'limitation_condition', true);
//$results = get_post_meta($rule->ID, 'limitation_result', true);
if(current_user_can('manage_options')){
//var_dump($_GET['results']['errors']['name_en'][0]);
?>
<h3 class="wp-heading-inline"><?php echo __('Representatives list', 'synergy-ma-trans') ?></h3>
<div class="wrap">
    <?php if(isset($_GET['result']) && $_GET['result'] == 'success'){ ?>
        <div class="alert alert-success  alert-dismissible fade show" role="alert">
            <?php echo __('Your data', 'synergy-ma-trans') ?> <strong><?php echo __('Saved successfully!', 'synergy-ma-trans') ?> </strong>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php } if(isset($_GET['result']) && $_GET['result'] == 'error'){ ?>
        <div class="alert alert-danger  alert-dismissible fade show" role="alert">
            <?php echo __('Your data', 'synergy-ma-trans') ?> <strong><?php echo __('has errors!', 'synergy-ma-trans') ?> </strong>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php } ?>
</div>
<div class="wrap">
<!--    <ul class="subsubsub">-->
<!--        <li><a href="--><?php //echo admin_url().'admin.php?page=representatives' ?><!--" class="btn btn-outline-secondary btn-sm px-2 me-2">--><?php //echo __('All', 'synergy-ma-trans') ?><!--</a></li>-->
<!--        <li><a href="--><?php //echo admin_url().'admin.php?page=representatives&status=yes' ?><!--" class="btn btn-outline-secondary btn-sm px-2 me-2">--><?php //echo __('Active', 'synergy-ma-trans') ?><!--</a></li>-->
<!--        <li><a href="--><?php //echo admin_url().'admin.php?page=representatives&status=no' ?><!--" class="btn btn-outline-secondary btn-sm px-2 me-2">--><?php //echo __('Deactivated', 'synergy-ma-trans') ?><!--</a></li>-->
<!--    </ul>-->
    <?php if($myListTable->has_items()){ ?>
    <form id="representative-list-form" class="float-end" method="get">
        <input type="hidden" name="page" value="<?php echo $_REQUEST['page'] ?>" />
        <?php
        $myListTable->search_box(__('Search', 'synergy-ma-trans'), 'representative');
        ?>
        <div class="search-help">
            <p>
                <small><?php echo __('Search Representatives','synergy-ma-trans') ?></small>
            </p>
        </div>
    </form>
    <?php } ?>
</div>
<div class="wrap">
    <?php
    $myListTable->display();
    ?>
</div>
<?php }else{ ?>
    <h3 class="wp-heading-inline">
        <?php _e( 'You are mot authorized', 'synergy-ma-trans' ) ?>
    </h3>
<?php } ?>
