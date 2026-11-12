<?php
defined( 'ABSPATH' ) || exit;

if(current_user_can('manage_options')){

?>

<h3 class="wp-heading-inline"><?php echo __('Representative Withdraw Requests list', 'synergy-ma-trans') ?></h3>
<div class="wrap">
    <?php if(isset($_GET['result']) && $_GET['result'] == 'success'){ ?>
        <div class="alert alert-success  alert-dismissible fade show" role="alert">
            <?php echo __('Withdraw request', 'synergy-ma-trans') ?> <strong><?php echo __('Saved successfully!', 'synergy-ma-trans') ?> </strong>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php } if(isset($_GET['result']) && $_GET['result'] == 'error'){ ?>
        <div class="alert alert-danger  alert-dismissible fade show" role="alert">
            <?php echo __('Withdraw request', 'synergy-ma-trans') ?> <strong><?php echo __('has errors!', 'synergy-ma-trans') ?> </strong>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php } if(isset($_GET['result']) && $_GET['result'] == 'deleted'){ ?>
        <div class="alert alert-success  alert-dismissible fade show" role="alert">
            <?php echo __('Withdraw request', 'synergy-ma-trans') ?> <strong><?php echo __('deleted successfully!', 'synergy-ma-trans') ?> </strong>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php } ?>
</div>
<div class="wrap">
    <ul class="subsubsub">
        <li><a href="<?php echo admin_url().'admin.php?page=representatives-withdraw' ?>" class="btn btn-outline-secondary btn-sm px-2 me-2"><?php echo __('All', 'synergy-ma-trans') ?></a></li>
        <?php foreach($statuses as $key => $val){ ?>
            <li><a href="<?php echo admin_url().'admin.php?page=representatives-withdraw&status='.$key ?>" class="btn btn-outline-secondary btn-sm px-2 me-2"><?php echo $val ?></a></li>
        <?php } ?>
    </ul>
    <?php if($myListTable->has_items()){ ?>
    <form class="float-end" id="representative-withdraw-list-form" method="get">
        <input type="hidden" name="page" value="<?php echo $_REQUEST['page'] ?>" />
        <?php
        $myListTable->search_box(__('Search', 'synergy-ma-trans'), 'representativewithdraw');
        ?>
        <div class="search-help">
            <p>
                <small><?php echo __('Search Representatives','synergy-ma-trans') ?></small>
            </p>
        </div>
    </form>
    <?php } ?>
<!--    <a href="--><?php //echo admin_url().'admin.php?page=representatives-withdraw-new' ?><!--" class="btn btn-outline-success btn-sm px-2 float-end me-2">--><?php //echo __('New Withdraw Request', 'synergy-ma-trans') ?><!--</a>-->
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
