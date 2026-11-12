<?php
namespace SMA;

if( !class_exists( 'WP_List_Table' ) ) {
    require_once( ABSPATH . 'wp-admin/includes/class-wp-list-table.php' );
}
use WP_List_Table;
use WP_User_Query;

/**
 * Class RepresentativeVerifyList
 */
class RepresentativeVerifyList extends WP_List_Table {

    private $table_data = [];

    /**
     *
     * @Override of constructor
     * Constructor take 3 parameters:
     * singular : name of an element in the List Table
     * plural : name of all of the elements in the List Table
     * ajax : if List Table supports AJAX set to true
     *
     */

    function __construct() {

        parent::__construct(
            array(
                'singular'  => 'Represetative',
                'plural'    => 'Represetatives',
                'ajax'      => true
            )
        );

    }

    function get_columns(){
        $columns = array(
            //'cb'		=> '<input type="checkbox" name="represetative[]" value="%s" />', // to display the checkbox.
            'ID'		=> __( 'ID', 'synergy-ma-trans' ),
            'user_login'	=> __( 'User Login', 'synergy-ma-trans' ),
            'display_name'	=> __( 'Display Name', 'synergy-ma-trans' ),
            'registered' => __( 'Registered On', 'synergy-ma-trans' ),
            'status'	=> __( 'Status', 'synergy-ma-trans' ),
            'profile_doc'	=> __( 'Profile Doc', 'synergy-ma-trans' ),
            'profile'	=> __( 'Profile', 'synergy-ma-trans' ),
            'address_doc'	=> __( 'Address Doc', 'synergy-ma-trans' ),
            'address'	=> __( 'Address', 'synergy-ma-trans' ),
            //'company'	=> __( 'Company', 'synergy-ma-trans' ),
        );
        return $columns;
    }

    function prepare_items() {
        $columns = $this->get_columns();
        $hidden = array();
        $sortable = array();
        $per_page = 5;
        $current_page = $this->get_pagenum();
        $this->table_data = $this->get_table_data();
        $total_items = count($this->table_data);
        $this->set_pagination_args( array(
            'total_items' => $total_items,                  //WE have to calculate the total number of items
            'per_page'    => $per_page                     //WE have to determine how many items to show on a page
        ) );
        $this->_column_headers = array($columns, $hidden, $sortable);
        $this->items = $this->table_data;
    }

    function column_default( $item, $column_name ) {
        switch( $column_name ) {
            case 'ID':
            case 'status':
            case 'profile':
            case 'profile_doc':
            case 'registered':
            case 'user_login':
            case 'display_name':
            case 'address':
            case 'address_doc':
            //case 'company':
                return $item->$column_name;
            default:
                return print_r( $item, true ) ; //Show the whole array for troubleshooting purposes
        }
    }

    function get_sortable_columns() {
        $sortable_columns = array(
            'user_login'  => array('user_login',false),
            'display_name' => array('display_name',false),
            'user_registered'   => array('user_registered',false)
        );
        return $sortable_columns;
    }

//    function column_display_name($item) {
//        $actions = array(
//            'edit'      => sprintf('Edit',$_REQUEST['page'],'edit',$item->ID),
//            'delete'    => sprintf('Delete',$_REQUEST['page'],'delete',$item->ID),
//            'approve'    => sprintf('Approve',$_REQUEST['page'],'delete',$item->ID),
//        );
//
//        return sprintf('%1$s %2$s', $item->display_name, $this->row_actions($actions) );
//    }

//    function get_bulk_actions() {
//        $actions = array(
//            'delete'    => __('Delete', 'synergy-ma-trans')
//        );
//        return $actions;
//    }

    function column_cb($item) {
        return sprintf(
            '<input type="checkbox" name="representative[]" value="%s">', $item->ID
        );
    }

    function column_user_login($item) {
        return '<a href="'.get_admin_url().'user-edit.php?user_id='.$item->ID.'" class="link" >'. $item->user_login.'</a>';
    }

    function column_status($item) {
        $id_verify = get_user_meta( $item->ID, 'representative_personal_verify_status', true);
        $address_verify = get_user_meta( $item->ID, 'representative_address_verify_status', true);
        if($id_verify == 'approved' && $address_verify == 'approved'){
            $val = true;
        }else{
            $val = false;
        }
        //$val = get_user_meta($item->ID, 'representative_docs_approve', true);
        return '<div class="request-status-field-'. $item->ID . '">' . ($val == true ?
            '<span class="badge text-bg-success">' .__('Approved','synergy-ma-trans') . '</span>' :
            '<span class="badge text-bg-danger">' .__('Not Approved','synergy-ma-trans'). '</span>') . '</div>';
    }

    function column_registered($item) {
        $tarikh = getTarikh();
        return $tarikh->tarikhshamsi('O', $item->user_registered);
    }

    function column_profile($item) {
        $personalInfo = get_user_meta($item->ID, 'representative_personal_info', true);
        ?>
        <?php if(is_array($personalInfo)){ ?>
        <div class="d-flex flex-column">
            <div class="d-flex flex-row">
                <span class="info me-2"><?php echo $personalInfo['firstname'] ?></span>
                <span class="info"><?php echo $personalInfo['lastname'] ?></span>
            </div>
            <span class="info"><?php echo $personalInfo['tel'] ?? '---' ?></span>
            <span class="info"><?php echo $personalInfo['mobile'] ?? '---' ?></span>
            <span class="info"><?php echo $personalInfo['nationalcode'] ?? '---' ?></span>
            <span class="info"><?php echo $personalInfo['email'] ?? '---' ?></span>
            <a onclick="jQuery('#shaba-<?php echo $item->ID ?>').toggleClass('d-none')" class="info me-2"><?php echo $personalInfo['bank'] ?? '---' ?></a>
            <span id="shaba-<?php echo $item->ID ?>" class="d-none"><?php echo $personalInfo['shaba'] ?? '---' ?></span>
            <span class="info"><?php echo $personalInfo['description'] ?? '---' ?></span>
        </div>
            <?php }else{ ?>
            <div class="d-flex"><p><?php echo __('Not Submitted', 'synergy-ma-trans'); ?></p></div>
            <?php } ?>
        <?php

    }

    function column_profile_doc($item) {
        $personalInfo = get_user_meta($item->ID, 'representative_personal_info', true);
        $status = get_user_meta($item->ID, 'representative_personal_verify_status', true);
        $file = isset($personalInfo['files']) ? array_values($personalInfo['files']) : null;
        $file_url = $file <> null ? $file[0]['url'] : '';
        $bg = $status == 'approved' ? 'success' : ($status == 'rejected' ? 'danger' : 'warning');

        if ( $personalInfo <> false ) {
            ?>
            <form method="post" action="#" class="synergy-admin-rep-action">
                <?php wp_nonce_field( 'synergy_rep_admin_nonce_action', 'synergy_rep_admin_nonce_action' ); ?>
                <div class="id_type_wrapper">
                    <p class="id_status w-100 text-center fs-6 bg-<?php echo $bg ?> bg-opacity-25 rounded mb-3">
                        <?php
                        //echo _e( 'Type : ', 'synergy-ma-trans' );
                        echo __(ucwords($status),'synergy-ma-trans');
                        ?>
                    </p>
                    <a href="<?php echo esc_url( $file_url ); ?>" target="_blank" class="d-block">
                        <img class="w-100 synergy_v_id synergy-gravatar-img" src="<?php echo esc_url( $file_url ); ?>"><br/>
                    </a>
                    <p class="id_type w-100 text-center fs-6 bg-dark bg-opacity-10 rounded mt-3">
                            <?php
                            //echo _e( 'Type : ', 'synergy-ma-trans' );
                            echo __(ucwords( $personalInfo['type']),'synergy-ma-trans');
                            ?>
                    </p>
                    <input type="hidden" class="synergy-file-field" value="<?php echo $personalInfo['type']; ?>" name="synergy_v_id_type">
                </div>

                <div class="row-actions">
                    <?php if ( $status === 'submitted' ) { ?>
                        <span class="edit"><a onclick="changeVerifyStatus(this,'<?php echo $item->ID ?>','personal','approved')" href="#" class="synergy-rep-personal-action" data-type="id" data-status="approved"><?php esc_html_e( 'Approve', 'synergy-ma-trans' ); ?></a> | </span>
                        <span class="edit"><a onclick="changeVerifyStatus(this,'<?php echo $item->ID ?>','personal','rejected')" href="#" class="synergy-rep-personal-action" data-type="id" data-status="rejected"><?php esc_html_e( 'Reject', 'synergy-ma-trans' ); ?></a></span>

                    <?php } elseif ( $status === 'approved' ) { ?>
                        <span class="edit"><a onclick="changeVerifyStatus(this,'<?php echo $item->ID ?>','personal','rejected')" href="#" class="synergy-rep-personal-action" data-type="id" data-status="rejected"><?php esc_html_e( 'Reject', 'synergy-ma-trans' ); ?></a></span>

                    <?php } elseif ( $status === 'rejected' ) { ?>
                        <span class="edit"><a onclick="changeVerifyStatus(this,'<?php echo $item->ID ?>','personal','approved')" href="#" class="synergy-rep-personal-action" data-type="id" data-status="approved"><?php esc_html_e( 'Approve', 'synergy-ma-trans' ); ?></a></span>

                    <?php } ?>
                </div>
            </form>
        <?php
        }else{
            echo __('Not Submitted', 'synergy-ma-trans');
        }
    }

    function column_address($item) {
        $addressInfo = get_user_meta($item->ID, 'representative_address_info', true);
        $states = synergy_get_ir_states();
        ?>
        <?php if(is_array($addressInfo)){ ?>
            <div class="d-flex flex-column">
                <span class="info"><?php echo $addressInfo['address'] ?? '---' ?></span>
                <span class="info"><?php echo $addressInfo['address'] ?? '---' ?></span>
                <span class="info"><?php echo $addressInfo['state'] ? $states[$addressInfo['state']] : '---' ?></span>
                <span class="info"><?php echo $addressInfo['postalcode'] ?? '---' ?></span>
            </div>
        <?php }else{ ?>
            <div class="d-flex"><p><?php echo __('Not Submitted', 'synergy-ma-trans'); ?></p></div>
        <?php } ?>
        <?php
    }

    function column_address_doc($item) {
        $addressInfo = get_user_meta($item->ID, 'representative_address_info', true);
        $addressstatus = get_user_meta($item->ID, 'representative_address_verify_status', true);
        $file = isset($addressInfo['files']) ? array_values($addressInfo['files']) : null;
        $file_url = $file <> null ? $file[0]['url'] : '';
        $bg = $addressstatus == 'approved' ? 'success' : ($addressstatus == 'rejected' ? 'danger' : 'warning');

        if ( $addressInfo <> false ) {
            ?>
            <form method="post" action="#" class="synergy-admin-rep-action">
                <?php wp_nonce_field( 'synergy_rep_admin_nonce_action', 'synergy_rep_admin_nonce_action' ); ?>
                <div class="id_type_wrapper">
                    <p class="id_status w-100 text-center fs-6 bg-<?php echo $bg ?> bg-opacity-25 rounded mb-3">
                        <?php
                        //echo _e( 'Type : ', 'synergy-ma-trans' );
                        echo __(ucwords($addressstatus),'synergy-ma-trans');
                        ?>
                    </p>
                    <a href="<?php echo esc_url( $file_url ); ?>" target="_blank" class="d-block">
                        <img class="w-100 synergy_v_id synergy-gravatar-img" src="<?php echo esc_url( $file_url ); ?>"><br/>
                    </a>
                </div>

                <div class="row-actions">
                    <?php if ( $addressstatus === 'submitted' ) { ?>
                        <span class="edit"><a onclick="changeVerifyStatus(this,'<?php echo $item->ID ?>','address','approved')" href="#" class="synergy-rep-address-action" data-type="id" data-status="approved"><?php esc_html_e( 'Approve', 'synergy-ma-trans' ); ?></a> | </span>
                        <span class="edit"><a onclick="changeVerifyStatus(this,'<?php echo $item->ID ?>','address','rejected')" href="#" class="synergy-rep-address-action" data-type="id" data-status="rejected"><?php esc_html_e( 'Reject', 'synergy-ma-trans' ); ?></a></span>

                    <?php } elseif ( $addressstatus === 'approved' ) { ?>
                        <span class="edit"><a onclick="changeVerifyStatus(this,'<?php echo $item->ID ?>','address','rejected')" href="#" class="synergy-rep-address-action" data-type="id" data-status="disapproved"><?php esc_html_e( 'Reject', 'synergy-ma-trans' ); ?></a></span>

                    <?php } elseif ( $addressstatus === 'rejected' ) { ?>
                        <span class="edit"><a onclick="changeVerifyStatus(this,'<?php echo $item->ID ?>','address','approved')" href="#" class="synergy-rep-address-action" data-type="id" data-status="approved"><?php esc_html_e( 'Approve', 'synergy-ma-trans' ); ?></a></span>

                    <?php } ?>
                </div>
            </form>
            <?php
        }else{
            echo __('Not Submitted', 'synergy-ma-trans');
        }
    }

    function column_company($item) {
        $company =  get_user_meta( $item->ID, 'representative_company', true);
        return 'Company';
    }

    function column_actions($item) {
        /*
        <a onclick="change_representative_request_status(<?php echo  $item->ID ?>)" href="#" class="btn btn-sm btn-outline-secondary  change-representative-request-status mb-1" ><?php echo  __('Change Document Status', 'synergy-ma-trans') ?></a>
        <a href="<?php echo get_admin_url().'admin.php?page=representative-data&uid='.$item->ID ?>" class="btn btn-sm btn-outline-secondary mb-1" ><?php echo __('Edit & Docs', 'synergy-ma-trans') ?></a>
        */
        ?>
        <div class="d-flex flex-column justify-content-center">
            <a onclick="change_representative_status(<?php echo $item->ID ?>)" href="#" class="btn btn-sm btn-outline-secondary  change-representative-status mb-1" id="change-representative-status-<?php echo $item->ID ?>" ><?php echo  __('Change Status', 'synergy-ma-trans') ?></a>
            <a href="<?php echo get_admin_url().'edit.php?s&post_status=all&post_type=shop_order&_customer_user='.$item->ID ?>" class="btn btn-sm btn-outline-secondary representative-orders mb-1" ><?php echo  __('Orders', 'synergy-ma-trans') ?></a>
        </div>
        <?php
    }

    function add_options() {
        global $myListTable;

        $option = 'per_page';
        $args = array(
            'label' => 'Representative',
            'default' => 10,
            'option' => 'representative_per_page'
        );
        add_screen_option( $option, $args );
    }

    function no_items() {
        _e( 'No representative verification found.', 'synergy-ma-trans' );
    }

    private function get_table_data() {
        global $wpdb;
        $search = ( isset( $_REQUEST['s'] ) ) ? sanitize_text_field($_REQUEST['s']) : false;
        $verify = ( isset( $_REQUEST['verify'] ) ) ? sanitize_text_field($_REQUEST['verify']) : false;
        $compare = $verify == 'notsubmitted' ? 'NOT EXISTS' : '=';
        $status = ( isset( $_REQUEST['status'] ) ) ? sanitize_text_field($_REQUEST['status']) : false;

        $wpdb_table = $wpdb->prefix . 'users';
        $wpdb_table_meta = $wpdb->prefix . 'usermeta';
        // B4 (Phase 1): sort parameters whitelisted against this table's
        // own sortable columns; the capability storage key respects the
        // network/site table prefix.
        $orderby = synergy_safe_list_orderby(
            array_keys( $this->get_sortable_columns() ),
            isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['orderby'] ) ) : '',
            'user_registered'
        );
        $order = synergy_safe_list_order(
            isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['order'] ) ) : ''
        );
        $args = array(
            'orderby' => $orderby,
            'order' => $order,
            'meta_query' => array(
                'relation' => 'AND',
                array(
                    'key' => $wpdb->prefix . 'capabilities',
                    'value' => 'representative',
                    'compare' => 'like'
                ),
            )
        );
        if($search) {
            $args['search'] = "*{$search}*";
        }
        if($verify) {
            $search_verify = array(
                'relation' => 'OR',
                array(
                    'key' => 'representative_personal_verify_status',
                    'value' => $verify,
                    'compare' => $compare
                ),
                array(
                    'key' => 'representative_address_verify_status',
                    'value' => $verify,
                    'compare' => $compare
                ),
            );
            $args['meta_query'][] = $search_verify;
        }
        $user_query = new WP_User_Query( $args );
//        ini_set('xdebug.var_display_max_depth', 10);
//        ini_set('xdebug.var_display_max_children', 256);
//        ini_set('xdebug.var_display_max_data', 1024);
//        var_dump($user_query);wp_die();
//        var_dump($user_query->request);wp_die();
        // query output_type will be an associative array with ARRAY_A.
        $query_results = $user_query->get_results();

        // return result array to prepare_items.
        //var_dump($query_results);wp_die();
        return $query_results;
    }

}
