<?php
namespace SMA;

if( !class_exists( 'WP_List_Table' ) ) {
    require_once( ABSPATH . 'wp-admin/includes/class-wp-list-table.php' );
}
use WP_List_Table;

/**
 * Class RepresentativeList
 */
class RepresentativeList extends WP_List_Table {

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
            'cb'		=> '<input type="checkbox" name="represetative[]" value="%s" />', // to display the checkbox.
            'ID'		=> __( 'ID', 'synergy-ma-trans' ),
            'status'	=> __( 'Status', 'synergy-ma-trans' ),
            'rstatus'	=> __( 'Document Status', 'synergy-ma-trans' ),
            'user_login'	=> __( 'User Login', 'synergy-ma-trans' ),
            'display_name'	=> __( 'Display Name', 'synergy-ma-trans' ),
            'user_registered' => __( 'Registered On', 'synergy-ma-trans' ),
            //'total_orders'    => __('Total Orders', 'synergy-ma-trans'),
            'commissioned_orders'    => __('Total Orders', 'synergy-ma-trans'),
            'commissions'      => __('Commissions', 'synergy-ma-trans'),
            'withdraws'      => __('Withdraws', 'synergy-ma-trans'),
            'remain'      => __('Remain', 'synergy-ma-trans'),
            'actions'      => __('Actions', 'synergy-ma-trans'),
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
            case 'rstatus':
            case 'user_login':
            case 'display_name':
            case 'user_registered':
            case 'orders':
            case 'commissions':
                return $item[ $column_name ];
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
//            'edit'      => sprintf('Edit',$_REQUEST['page'],'edit',$item['ID']),
//            'delete'    => sprintf('Delete',$_REQUEST['page'],'delete',$item['ID']),
//            'approve'    => sprintf('Approve',$_REQUEST['page'],'delete',$item['ID']),
//        );
//
//        return sprintf('%1$s %2$s', $item['display_name'], $this->row_actions($actions) );
//    }

//    function get_bulk_actions() {
//        $actions = array(
//            'delete'    => __('Delete', 'synergy-ma-trans')
//        );
//        return $actions;
//    }

    function column_cb($item) {
        return sprintf(
            '<input type="checkbox" name="representative[]" value="%s">', $item['ID']
        );
    }

    function column_user_login($item) {
        return '<a href="'.get_admin_url().'user-edit.php?user_id='.$item['ID'].'" class="link" >'. $item['user_login'].'</a>';
    }

    function column_status($item) {
        $val = get_user_meta($item['ID'], 'synergy_enable_selling', true);
        return '<div class="status-field-'. $item['ID'] . '">' . ($val == 'yes' ?
            '<span class="badge text-bg-success">' .__('Active','synergy-ma-trans') . '</span>' :
            '<span class="badge text-bg-danger">' .__('Deactivated','synergy-ma-trans'). '</span>') . '</div>';
    }

    function column_rstatus($item) {
        $id_verify = get_user_meta( $item['ID'], 'representative_personal_verify_status', true);
        $address_verify = get_user_meta( $item['ID'], 'representative_address_verify_status', true);
        if($id_verify == 'approved' && $address_verify == 'approved'){
            $val = true;
        }else{
            $val = false;
        }
        //$val = get_user_meta($item['ID'], 'representative_docs_approve', true);
        return '<div class="request-status-field-'. $item['ID'] . '">' . ($val == true ?
            '<span class="badge text-bg-success">' .__('Approved','synergy-ma-trans') . '</span>' :
            '<span class="badge text-bg-danger">' .__('Not Approved','synergy-ma-trans'). '</span>') . '</div>';
    }

    function column_user_registered($item) {
        $tarikh = getTarikh();
        return $tarikh->tarikhshamsi('O', $item['user_registered']);
    }

    function column_commissions($item) {
        $sum_commissions = get_customer_total_commission($item['ID']);
        return number_format($sum_commissions);
    }

    function column_commissioned_orders($item) {
        $sum_orders = get_customer_total_completed_order($item['ID']);
        return number_format($sum_orders);
    }

    function column_withdraws($item) {
        $sum_orders = get_customer_total_withdraws($item['ID']);
        return number_format($sum_orders);
    }

    function column_remain($item) {
        $sum_orders = get_representative_remain($item['ID']);
        return number_format($sum_orders);
    }

    function column_actions($item) {
        /*
        <a onclick="change_representative_request_status(<?php echo  $item['ID'] ?>)" href="#" class="btn btn-sm btn-outline-secondary  change-representative-request-status mb-1" ><?php echo  __('Change Document Status', 'synergy-ma-trans') ?></a>
        <a href="<?php echo get_admin_url().'admin.php?page=representative-data&uid='.$item['ID'] ?>" class="btn btn-sm btn-outline-secondary mb-1" ><?php echo __('Edit & Docs', 'synergy-ma-trans') ?></a>
        */
        ?>
        <div class="d-flex flex-column justify-content-center">
            <a onclick="change_representative_status(<?php echo $item['ID'] ?>)" href="#" class="btn btn-sm btn-outline-secondary  change-representative-status mb-1" id="change-representative-status-<?php echo $item['ID'] ?>" ><?php echo  __('Change Status', 'synergy-ma-trans') ?></a>
            <a href="<?php echo get_admin_url().'edit.php?s&post_status=all&post_type=shop_order&_customer_user='.$item['ID'] ?>" class="btn btn-sm btn-outline-secondary representative-orders mb-1" ><?php echo  __('Orders', 'synergy-ma-trans') ?></a>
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
        _e( 'No representative found.', 'synergy-ma-trans' );
    }

    /**
     * @Override of display method
     */

//    function display() {
//
//        /**
//         * Adds a nonce field
//         */
//        wp_nonce_field( 'ajax-custom-list-nonce', '_ajax_custom_list_nonce' );
//
//        /**
//         * Adds field order and orderby
//         */
//        echo '<input type="hidden" id="order" name="order" value="' . $this->_pagination_args['order'] . '" />';
//        echo '<input type="hidden" id="orderby" name="orderby" value="' . $this->_pagination_args['orderby'] . '" />';
//
//        parent::display();
//    }

    /**
     * @Override ajax_response method
     */

    function ajax_response() {

        check_ajax_referer( 'ajax-custom-list-nonce', '_ajax_custom_list_nonce' );

        $this->prepare_items();

        extract( $this->_args );
        extract( $this->_pagination_args, EXTR_SKIP );

        ob_start();
        if ( ! empty( $_REQUEST['no_placeholder'] ) )
            $this->display_rows();
        else
            $this->display_rows_or_placeholder();
        $rows = ob_get_clean();

        ob_start();
        $this->print_column_headers();
        $headers = ob_get_clean();

        ob_start();
        $this->pagination('top');
        $pagination_top = ob_get_clean();

        ob_start();
        $this->pagination('bottom');
        $pagination_bottom = ob_get_clean();

        $response = array( 'rows' => $rows );
        $response['pagination']['top'] = $pagination_top;
        $response['pagination']['bottom'] = $pagination_bottom;
        $response['column_headers'] = $headers;

        if ( isset( $total_items ) )
            $response['total_items_i18n'] = sprintf( _n( '1 item', '%s items', $total_items ), number_format_i18n( $total_items ) );

        if ( isset( $total_pages ) ) {
            $response['total_pages'] = $total_pages;
            $response['total_pages_i18n'] = number_format_i18n( $total_pages );
        }

        die( json_encode( $response ) );
    }

    private function get_table_data() {
        global $wpdb;
        $search = ( isset( $_REQUEST['s'] ) ) ? sanitize_text_field($_REQUEST['s']) : false;
        $status = ( isset( $_REQUEST['status'] ) ) ? sanitize_text_field($_REQUEST['status']) : false;

        $do_search = ( $search ) ? $wpdb->prepare(" AND (u.display_name LIKE '%%%s%%' OR u.user_login LIKE '%%%s%%')", $search, $search ) : '';
        $do_status = ( $status ) ? $wpdb->prepare(" AND (m.meta_key = 'synergy_enable_selling' AND m.meta_value LIKE '%%%s%%')", $status ) : '';

        $wpdb_table = $wpdb->prefix . 'users';
        $wpdb_table_meta = $wpdb->prefix . 'usermeta';
        // B4 (Phase 1): the admin sort parameters are whitelisted against
        // this table's own sortable columns (never injected into SQL raw).
        $orderby = synergy_safe_list_orderby(
            array_keys( $this->get_sortable_columns() ),
            isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['orderby'] ) ) : '',
            'user_registered'
        );
        $order = synergy_safe_list_order(
            isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['order'] ) ) : ''
        );

        $user_query = "SELECT
                        u.user_login, u.display_name, u.user_registered, u.ID
                      FROM
                        $wpdb_table u
                      LEFT JOIN $wpdb_table_meta m  ON u.ID = m.user_id
                      WHERE m.meta_key = '{$wpdb->prefix}capabilities' AND m.meta_value LIKE '%representative%'
                      $do_search
                      $do_status
                      ORDER BY $orderby $order";

        // query output_type will be an associative array with ARRAY_A.
        $query_results = $wpdb->get_results( $user_query, ARRAY_A  );

        // return result array to prepare_items.
        //var_dump($query_results);wp_die();
        return $query_results;
    }

}
