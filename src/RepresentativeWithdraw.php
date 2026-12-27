<?php

namespace SMA;

use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use stdClass;

/**
 * Class representativeWithdraw
 */
class RepresentativeWithdraw
{


    function __construct(){
        add_action( 'init', [$this, 'add_new_representative_withdraw_init'] );
        add_action( 'add_meta_boxes', [$this, 'add_custom_meta_boxes_for_representative_withdraw'] );
        add_action( 'save_post', [$this, 'save_representative_withdraw_meta_data'] );
        add_action( 'admin_post_admin_representative_withdraw_submit', [$this, 'admin_representative_withdraw_submit'] );
        add_action( 'admin_post_admin_representative_withdraw_delete', [$this, 'admin_representative_withdraw_delete'] );
        //add_action( 'admin_post_nopriv_wp_meetings_submit', [$this, 'wp_meetings_submit'] );
    }

    function add_new_representative_withdraw_init() {
        $labels = array(
            'name'                  => _x( 'representative Withdraw', 'Post type general name', 'synergy-ma-trans' ),
            'singular_name'         => _x( 'representative Withdraw', 'Post type singular name', 'synergy-ma-trans' ),
            'menu_name'             => _x( 'representative Withdraws', 'Admin Menu text', 'synergy-ma-trans' ),
            'name_admin_bar'        => _x( 'representative Withdraw', 'Add New on Toolbar', 'synergy-ma-trans' ),
            'add_new'               => __( 'Add New representative Withdraw', 'synergy-ma-trans' ),
            'add_new_item'          => __( 'Add New representative Withdraw', 'synergy-ma-trans' ),
            'new_item'              => __( 'New representative Withdraw', 'synergy-ma-trans' ),
            'edit_item'             => __( 'Edit representative Withdraw', 'synergy-ma-trans' ),
            'view_item'             => __( 'View representative Withdraw', 'synergy-ma-trans' ),
            'all_items'             => __( 'All representative Withdraw', 'synergy-ma-trans' ),
            'search_items'          => __( 'Search representative Withdraw', 'synergy-ma-trans' ),
            'parent_item_colon'     => __( 'Parent representative Withdraws:', 'synergy-ma-trans' ),
            'not_found'             => __( 'No representative Withdraw found.', 'synergy-ma-trans' ),
            'not_found_in_trash'    => __( 'No representative Withdraws found in Trash.', 'synergy-ma-trans' ),
            'featured_image'        => _x( 'representative Withdraw Cover Image', 'Overrides the “Featured Image” phrase for this post type. Added in 4.3', 'synergy-ma-trans' ),
            'set_featured_image'    => _x( 'Set cover image', 'Overrides the “Set featured image” phrase for this post type. Added in 4.3', 'synergy-ma-trans' ),
            'remove_featured_image' => _x( 'Remove cover image', 'Overrides the “Remove featured image” phrase for this post type. Added in 4.3', 'synergy-ma-trans' ),
            'use_featured_image'    => _x( 'Use as cover image', 'Overrides the “Use as featured image” phrase for this post type. Added in 4.3', 'synergy-ma-trans' ),
            'archives'              => _x( 'representative Withdraw archives', 'The post type archive label used in nav menus. Default “Post Archives”. Added in 4.4', 'synergy-ma-trans' ),
            'insert_into_item'      => _x( 'Insert into representative Withdraw', 'Overrides the “Insert into post”/”Insert into page” phrase (used when inserting media into a post). Added in 4.4', 'synergy-ma-trans' ),
            'uploaded_to_this_item' => _x( 'Uploaded to this representative Withdraw', 'Overrides the “Uploaded to this post”/”Uploaded to this page” phrase (used when viewing media attached to a post). Added in 4.4', 'synergy-ma-trans' ),
            'filter_items_list'     => _x( 'Filter representative Withdraws list', 'Screen reader text for the filter links heading on the post type listing screen. Default “Filter posts list”/”Filter pages list”. Added in 4.4', 'synergy-ma-trans' ),
            'items_list_navigation' => _x( 'representative Withdraws list navigation', 'Screen reader text for the pagination heading on the post type listing screen. Default “Posts list navigation”/”Pages list navigation”. Added in 4.4', 'synergy-ma-trans' ),
            'items_list'            => _x( 'representative Withdraws list', 'Screen reader text for the items list heading on the post type listing screen. Default “Posts list”/”Pages list”. Added in 4.4', 'synergy-ma-trans' ),
        );

        $args = array(
            'labels'             => $labels,
            'public'             => true,
            'publicly_queryable' => true,
            'show_ui'            => false,
            'show_in_menu'       => false,
            'taxonomies'         => array('post_tag'),
            'query_var'          => true,
            'rewrite'            => array( 'slug' => 'rep_withdraw' ),
            'capability_type'    => 'post',
            'has_archive'        => true,
            'hierarchical'       => false,
            'menu_position'      => 5,
            'supports'           => array( 'title', 'editor','author', 'post-formats', 'custom-fields', 'publicize' ),
        );

        register_post_type( 'rep_withdraw_type', $args );
        unregister_taxonomy_for_object_type( 'category', 'rep_withdraw_type' );
        flush_rewrite_rules();
    }
    function add_custom_meta_boxes_for_representative_withdraw(){

        add_meta_box(
            'representative_withdraw_amount',
            'representative Withdraw Amount',
            'representative_withdraw_amount_box_html',
            'rep_withdraw_type',                            // Post type
            'side'
        );
        add_meta_box(
            'representative_withdraw_status',
            'representative Withdraw Status',
            'representative_withdraw_status_box_html',
            'rep_withdraw_type',                            // Post type
            'side'
        );
        add_meta_box(
            'representative_withdraw_User',
            'representative Withdraw User',
            'representative_withdraw_user_box_html',
            'rep_withdraw_type',                            // Post type
            'side'
        );
        add_meta_box(
            'representative_withdraw_description',
            'representative Withdraw Description',
            'representative_withdraw_description_box_html',
            'rep_withdraw_type',                            // Post type
            'side'
        );
    }

    function representative_withdraw_amount_box_html( $post ) {
        $value = get_post_meta($post->ID, 'representative_withdraw_amount', true);
        ?>
        <input name="synergy-representative_withdraw[amount]" id="representative_withdraw_amount_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }

    function representative_withdraw_status_box_html( $post ) {
        $value = get_post_meta($post->ID, 'representative_withdraw_status', true);
        ?>
        <input name="synergy-representative_withdraw[status]" id="representative_withdraw_status_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }

    function representative_withdraw_user_box_html( $post ) {
        $value = get_post_meta($post->ID, 'representative_withdraw_user', true);
        ?>
        <input name="synergy-representative_withdraw[user]" id="representative_withdraw_status_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }

    function representative_withdraw_description_box_html( $post ) {
        $value = get_post_meta($post->ID, 'representative_withdraw_description', true);
        ?>
        <input name="synergy-representative_withdraw[description]" id="representative_withdraw_description_field" class="postbox" value="<?php echo esc_attr( $value ) ?>" />
        <?php
    }


    function save_representative_withdraw_meta_data($post_id){

        if ( isset( $_POST['synergy-representative_withdraw']['amount'] ) ) {
            update_post_meta(
                $post_id,
                'representative_withdraw_amount',
                sanitize_text_field( $_POST['synergy-representative_withdraw']['amount'] )

            );
        }
        if ( isset( $_POST['synergy-representative_withdraw']['status'] ) ) {
            update_post_meta(
                $post_id,
                'representative_withdraw_status',
                sanitize_text_field( $_POST['synergy-representative_withdraw']['status'] )

            );
        }
        if ( isset( $_POST['synergy-representative_withdraw']['user'] ) ) {
            update_post_meta(
                $post_id,
                'representative_withdraw_user',
                sanitize_text_field( $_POST['synergy-representative_withdraw']['user'] )

            );
        }
        if ( isset( $_POST['synergy-representative_withdraw']['description'] ) ) {
            update_post_meta(
                $post_id,
                'representative_withdraw_description',
                sanitize_text_field( $_POST['synergy-representative_withdraw']['description'] )

            );
        }
    }
    function representative_withdraw_submit_notice(){
        global $pagenow;
        if ( $pagenow == 'admin.php' && $_GET['page'] == 'representative-withdraw' && isset($_GET['result']) && $_GET['result'] == 'success' ) {
            echo '<div class="notice notice-success is-dismissible">
             <p>'.__('Your data saved', 'synergy-ma-trans').'! :)</p>
         </div>';
        }
    }

    function representative_withdraw_submit_error_notice(){
        global $pagenow;
        if ( $pagenow == 'admin.php' && $_GET['page'] == 'representative-withdraw' && isset($_GET['result']) && $_GET['result'] == 'error' ) {
            echo '<div class="notice notice-error is-dismissible">
             <p>'.__('Your data has errors', 'synergy-ma-trans').'! :(</p>
         </div>';
        }
    }

    function check_synergy_representative_withdraw( $data ) {

        $errors = new WP_Error();

        if(!isset($data) || empty($data['submit']))
        {
            $errors->add('submit', __('Please fill up security correctly !', 'synergy-ma-trans'));
        }

        // P7.5-S5: the amount must be a scalar numeric value BEFORE any
        // numeric comparison. Pre-fix, numericity was never checked: on
        // PHP 7.4 a non-numeric amount was silently accepted (implicit
        // coercion → 0) and stored as withdraw meta (a later fatal for
        // number_format() on PHP 8 pages); on PHP 8 rejection was only
        // accidental string-comparison semantics. Legitimate behavior is
        // preserved: empty/'0' amounts stay rejected, numeric amounts are
        // compared to the representative balance exactly as before.
        $wd_amount = isset( $data['amount'] ) && is_scalar( $data['amount'] ) ? (string) $data['amount'] : '';
        if ( empty( $wd_amount ) || ! is_numeric( $wd_amount ) )
        {
            $errors->add('amount', __('Please fill up amount correctly !', 'synergy-ma-trans'));
        }
        elseif ( $wd_amount > get_representative_remain(get_current_user_id()) )
        {
            $errors->add('amount', __('Your request is more than your balance!', 'synergy-ma-trans'));
        }

        return $errors;

    }

    function admin_representative_withdraw_submit(){

        global $wpdb;

        //var_dump($_POST);wp_die();

        // REP-WD-1 (Phase 1.5, step 7): the withdraw admin screens are
        // manage_options menus, so this admin-post endpoint requires that
        // capability; previously any logged-in account could create or
        // update withdraw records with caller-controlled amount/status/user
        // meta (financial-record forgery).
        $admin_wd_list_url = esc_url_raw( wp_unslash( admin_url('admin.php?page=representatives-withdraw') ) );
        if ( ! current_user_can( 'manage_options' ) ) {
            $status = 'error';
            add_action('admin_notices', [$this, 'representative_withdraw_submit_error_notice'], 999);
            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg( 'result', $status, $admin_wd_list_url )
                )
            );
            exit();
        }

        // REP-WD-1: replace the broken `!isset() && !wp_verify_nonce()` gate
        // (which accepted any present-but-invalid nonce) with a correct
        // either/or check.
        $admin_wd_nonce = isset( $_POST['synergy_representative_withdraw_nonce'] ) ? sanitize_key( wp_unslash( (string) $_POST['synergy_representative_withdraw_nonce'] ) ) : '';
        if ( '' === $admin_wd_nonce || ! wp_verify_nonce( $admin_wd_nonce, 'synergy_representative_withdraw_nonce' ) ) {
            $form_url_error = esc_url_raw( wp_unslash( admin_url('admin.php?page=representatives-withdraw&action=edit') ) );
            $status = 'error';
            add_action('admin_notices', [$this, 'representative_withdraw_submit_error_notice'], 999);
            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg( 'result', $status, $form_url_error )
                )
            );
            exit();
        }

        $admin_wd_id = ( isset( $_POST['synergy-representative-withdraw'] ) && is_array( $_POST['synergy-representative-withdraw'] ) && isset( $_POST['synergy-representative-withdraw']['id'] ) ) ? (string) $_POST['synergy-representative-withdraw']['id'] : '';
        $form_url = esc_url_raw( wp_unslash( admin_url('admin.php?page=representatives-withdraw&action=edit&wid='. $admin_wd_id) ) );
        $list_url = $admin_wd_list_url;
        $data = $_POST['synergy-representative-withdraw'];
        if(is_string($data)) {
            parse_str($_POST['synergy-representative-withdraw'], $data);
        }
        $errors = $this->check_synergy_representative_withdraw($data );

        //var_dump($list_url);wp_die();
        //var_dump($_POST);wp_die();


        if (!$errors->has_errors()) {

            $title = __('Withdraw request','synergy-ma-trans');
            $content = __('Withdraw request','synergy-ma-trans');
            //var_dump($data);die();
            if(isset($data['id'])){
                $wordpress_post = array(
                    'ID'           => $data['id'],
                    'post_title'   => $title,
                    'post_content' => $content,
                    'post_status'  => 'publish',
                    'post_type'    => 'rep_withdraw_type'
                );

                $postId = wp_update_post($wordpress_post, $errors);

            }else{
                $wordpress_post = array(
                    'post_title'   => $title,
                    'post_content' => $content,
                    'post_status'  => 'publish',
                    'post_type'    => 'rep_withdraw_type'
                );
                $postId = wp_insert_post( $wordpress_post, $errors);
            }
                if($data['amount']) {
                    update_post_meta($postId, 'representative_withdraw_amount', sanitize_text_field($data['amount']));
                }
                if($data['status']) {
                    update_post_meta($postId, 'representative_withdraw_status', sanitize_text_field($data['status']));
                }
                if($data['user']) {
                    update_post_meta($postId, 'representative_withdraw_user', sanitize_text_field($data['user']));
                }
                if($data['description']) {
                    update_post_meta($postId, 'representative_withdraw_description', sanitize_text_field($data['description']));
                }


            // code

            $status = 'success';

            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg( 'result', $status, $list_url )
                )
            );

            exit();

        }

        wp_safe_redirect(
            esc_url_raw(add_query_arg( 'results', $errors, add_query_arg( 'result', 'error', $form_url ) ))
        );
        exit();

    }

    function admin_representative_withdraw_delete(){
        $admin_wd_list_url = esc_url_raw( wp_unslash( admin_url('admin.php?page=representatives-withdraw') ) );

        // B1 (Phase 1): correct nonce gate — a missing or invalid nonce must
        // fail (the former admin form had no nonce at all, so this
        // admin-post delete endpoint was CSRF-able).
        $admin_wd_delete_nonce = isset( $_POST['synergy_representative_withdraw_nonce'] ) ? sanitize_key( wp_unslash( (string) $_POST['synergy_representative_withdraw_nonce'] ) ) : '';
        if ( '' === $admin_wd_delete_nonce || ! wp_verify_nonce( $admin_wd_delete_nonce, 'synergy_representative_withdraw_nonce' ) ) {
            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg( 'result', 'error', $admin_wd_list_url )
                )
            );
            exit();
        }

        if( current_user_can( 'manage_options' ) && current_user_can( 'manage_woocommerce' ) ) {
            if (isset($_POST['synergy-representative-withdraw-delete']) && is_array($_POST['synergy-representative-withdraw-delete']) && isset($_POST['synergy-representative-withdraw-delete']['id']) && is_scalar( $_POST['synergy-representative-withdraw-delete']['id'] )) {

                // B1 (Phase 1): strict target parsing + type validation —
                // only actual rep_withdraw_type records may be deleted by
                // this endpoint; previously any numeric post id qualified.
                $raw_id = trim( (string) $_POST['synergy-representative-withdraw-delete']['id'] );
                if ( '' !== $raw_id && ctype_digit( $raw_id ) ) {
                    $id = (int) $raw_id;
                    $wd_target = get_post( $id );

                    if ( $wd_target && 'rep_withdraw_type' === $wd_target->post_type ) {
                        $metas = get_post_meta($id);
                        foreach ($metas as $key => $val) {
                            delete_post_meta($id, $key);
                        }

                        wp_delete_post($id);
                    }
                }
            }

            $list_url = esc_url_raw( wp_unslash( admin_url('admin.php?page=representatives-withdraw') ) );

            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg('result', 'deleted', $list_url)
                )
            );
        }
        exit();

    }

}
