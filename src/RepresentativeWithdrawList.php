<?php
namespace SMA;

if( !class_exists( 'WP_List_Table' ) ) {
    require_once( ABSPATH . 'wp-admin/includes/class-wp-list-table.php' );
}
use WP_List_Table;
use WP_Query;

/**
 * Class RepresentativeList
 */
class RepresentativeWithdrawList extends WP_List_Table {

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
                'singular'  => 'RepresetativeWithdraw',
                'plural'    => 'RepresetativeWithdraws',
                'ajax'      => true
            )
        );

    }

    function get_columns(){
        $columns = array(
            'cb'		=> '<input type="checkbox" name="represetative[]" value="%s" />', // to display the checkbox.
            'ID'		=> __( 'ID', 'synergy-ma-trans' ),
            'status'	=> __( 'Status', 'synergy-ma-trans' ),
            'post_author'	=> __( 'User', 'synergy-ma-trans' ),
            'amount'    => __('Amount', 'synergy-ma-trans'),
            'post_date'    => __('Request Date', 'synergy-ma-trans'),
            'actions'      => __('Actions', 'synergy-ma-trans'),
        );
        return $columns;
    }

    function prepare_items() {
        $user_search_key = isset( $_REQUEST['s'] ) ? wp_unslash( trim( $_REQUEST['s'] ) ) : '';
        $status = isset( $_REQUEST['status'] ) ? wp_unslash( trim( $_REQUEST['status'] ) ) : '';

        $columns = $this->get_columns();
        $hidden = array();
        $sortable = array();
        $per_page = 10;
        $current_page = $this->get_pagenum();
        $this->table_data = $this->get_table_data($per_page);
        $total_items = count($this->table_data);
        $this->set_pagination_args( array(
            'total_items' => $total_items,                  //WE have to calculate the total number of items
            'per_page'    => $per_page                     //WE have to determine how many items to show on a page
        ) );
        $data = array_slice($this->table_data,(($current_page-1)*$per_page),$per_page);
        $this->_column_headers = array($columns, $hidden, $sortable);
        $this->items = $data;
    }

    function column_default( $item, $column_name ) {
        switch( $column_name ) {
            case 'ID':
            case 'status':
            case 'user':
            case 'amount':
            case 'description':
            case 'post_date':
                return $item[ $column_name ];
            default:
                return print_r( $item, true ) ; //Show the whole array for troubleshooting purposes
        }
    }

    function get_sortable_columns() {
        $sortable_columns = array(
            'post_author'  => array('post_author',false),
            'post_date' => array('post_date',false),
        );
        return $sortable_columns;
    }

    function column_cb($item) {
        return sprintf(
            '<input type="checkbox" name="withdraw[]" value="%s">', $item['ID']
        );
    }

    function column_post_author($item) {
        $user = get_user_by('ID', $item['post_author']);
        return '<a href="'.get_admin_url().'user-edit.php?user_id='.$item['post_author'].'" class="link" >'. $user->display_name.'</a>';
    }

    function column_status($item) {
        $val = get_post_meta($item['ID'], 'representative_withdraw_status', true);
        return get_withdraw_status($val);
    }

    function column_user($item) {
        $val = get_post_meta($item['ID'], 'representative_withdraw_user', true);
        $user = get_user_by('ID',$val);
        return $user->display_name;
    }

    function column_description($item) {
        $val = get_post_meta($item['ID'], 'representative_withdraw_description', true);
        return $val;
    }

    function column_amount($item) {
        $sum = get_post_meta($item['ID'], 'representative_withdraw_amount', true);
        return $sum ? number_format($sum) : 0;
    }

    function column_post_date($item) {
        $tarikh = getTarikh();
        return $tarikh->tarikhshamsi('O', $item['post_date']);
    }

    function column_actions($item) {
        ?>
        <div class="d-flex flex-row justify-content-center">
            <a href="<?php echo get_admin_url().'admin.php?page=representatives-withdraw&action=edit&wid='.$item['ID'] ?>" id="rep-withdraw-modal-<?php echo $item['ID'] ?>" class="btn btn-sm btn-outline-secondary me-1 rep-withdraw-modal" ><?php echo __('Edit', 'synergy-ma-trans') ?></a>
            <form onsubmit="if(!confirm('<?php _e( 'Are you sure to delete?', 'synergy-ma-trans' ); ?>')){return false;}" method="post" action="<?php echo admin_url().'admin-post.php' ?>" id="synergy-representative-withdraw-delete-<?php echo $item['ID'] ?>" name="synergy-representative-withdraw-delete" >
                <input name='action' type="hidden" value='admin_representative_withdraw_delete'>
                <input name='synergy-representative-withdraw-delete[id]' type="hidden" value='<?php echo (int) $item['ID'] ?>'>
                <?php wp_nonce_field( 'synergy_representative_withdraw_nonce', 'synergy_representative_withdraw_nonce', false, true ) ?>
                <button class="btn btn-outline-danger w-100 btn-sm mb-1"><?php _e( 'Delete', 'synergy-ma-trans' ); ?></button>
            </form>
        </div>
        <?php
    }

    function add_options() {
        global $myListTable;

        $option = 'per_page';
        $args = array(
            'label' => 'RepresentativeWithdraw',
            'default' => 10,
            'option' => 'items_per_page'
        );
        add_screen_option( $option, $args );
    }

    function no_items() {
        _e( 'No withdraw request found.', 'synergy-ma-trans' );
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

    private function get_table_data($lim = 10) {
        global $wpdb;
        $search = ( isset( $_REQUEST['s'] ) ) ? sanitize_text_field($_REQUEST['s']) : false;
        $status = ( isset( $_REQUEST['status'] ) ) ? sanitize_text_field($_REQUEST['status']) : false;
        $do_search = ( $search ) ? $wpdb->prepare(" AND t.user_nicename LIKE '%%%s%%' ", $search ) : '';
        $do_status = ( $status ) ? $wpdb->prepare(" AND m.meta_key = 'withdraw_status' AND m.meta_value LIKE '%%%s%%' ", $status ) : '';


        $wpdb_table = $wpdb->prefix . 'posts';
        $wpdb_table_meta = $wpdb->prefix . 'postmeta';
        $wpdb_table_user = $wpdb->prefix . 'users';
        // B4 (Phase 1): the admin sort parameters are whitelisted against
        // this table's own sortable columns (never injected into SQL raw).
        $orderby = synergy_safe_list_orderby(
            array_keys( $this->get_sortable_columns() ),
            isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['orderby'] ) ) : '',
            'post_date'
        );
        $order = synergy_safe_list_order(
            isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['order'] ) ) : ''
        );

        $post_query = "SELECT DISTINCT
                        u.*
                      FROM
                        $wpdb_table u
                      LEFT JOIN $wpdb_table_meta m  ON u.ID = m.post_id
                      LEFT JOIN $wpdb_table_user t  ON t.ID = u.post_author
                      WHERE u.post_type = 'rep_withdraw_type'
                      $do_search
                      $do_status
                      ORDER BY $orderby $order";

        // query output_type will be an associative array with ARRAY_A.
        $query_results = $wpdb->get_results( $post_query, ARRAY_A  );

        // return result array to prepare_items.
        //var_dump($query_results);wp_die();
        return $query_results;
    }

    private function get_table_data_wpdb() {
        global $wpdb;

        $args = array(
            'post_type' 		=> 'rep_withdraw_type',
            'posts_per_page' 	=> 10,
            'paged' 			=> 1,
            'post_status'		=> 'publish',
//            'meta_query' => array(
//                array(
//                    'status'    => array(
//                        'key' => 'withdraw_status',
//                        'compare' => 'EXISTS'
//                    ),
//                )
//            ),
//            'meta_key' => 'withdraw_type',
            'orderby' => array(
                'post_date' => 'DESC',
            )
        );
        $wp_query = new WP_Query($args);
        $withdraws = $wpdb->get_results($wp_query->request, ARRAY_A);
        $withdraws_count = $wpdb->num_rows;
        if ( $wpdb->last_error ) {
            echo 'data error: ' . $wpdb->last_error;
        }

        // return result array to prepare_items.
        var_dump($withdraws);wp_die();
        return $withdraws;
    }

}
