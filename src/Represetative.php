<?php

namespace SMA;

use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use WP_Query;
use stdClass;

/**
 * Class Represetative
 */
class Represetative
{


    function __construct(){
        add_action( 'init', [$this, 'add_new_represetative_init'] );
        add_action( 'add_meta_boxes', [$this, 'add_custom_meta_boxes_for_represetative'] );
        add_action( 'save_post', [$this, 'save_represetative_meta_data'] );
        add_action( 'admin_post_represetative_submit', [$this, 'represetative_submit'] );
        add_action( 'admin_post_represetative_delete', [$this, 'represetative_delete'] );
        //add_action( 'admin_post_nopriv_wp_meetings_submit', [$this, 'wp_meetings_submit'] );
        add_action('admin_notices', [$this, 'represetative_submit_notice'], 999);
        add_action('admin_notices', [$this, 'represetative_submit_error_notice'], 999);
        add_filter( 'wp_insert_post_empty_content', [$this, 'check_synergy_represetative'], 9, 2 );
    }

    function add_new_represetative_init() {
        $labels = array(
            'name'                  => _x( 'Represetative', 'Post type general name', 'synergy-ma-trans' ),
            'singular_name'         => _x( 'Represetative', 'Post type singular name', 'synergy-ma-trans' ),
            'menu_name'             => _x( 'Represetatives', 'Admin Menu text', 'synergy-ma-trans' ),
            'name_admin_bar'        => _x( 'Represetative', 'Add New on Toolbar', 'synergy-ma-trans' ),
            'add_new'               => __( 'Add New Represetative', 'synergy-ma-trans' ),
            'add_new_item'          => __( 'Add New Represetative', 'synergy-ma-trans' ),
            'new_item'              => __( 'New Represetative', 'synergy-ma-trans' ),
            'edit_item'             => __( 'Edit Represetative', 'synergy-ma-trans' ),
            'view_item'             => __( 'View Represetative', 'synergy-ma-trans' ),
            'all_items'             => __( 'All Represetative', 'synergy-ma-trans' ),
            'search_items'          => __( 'Search Represetatives', 'synergy-ma-trans' ),
            'parent_item_colon'     => __( 'Parent Represetatives:', 'synergy-ma-trans' ),
            'not_found'             => __( 'No Represetative found.', 'synergy-ma-trans' ),
            'not_found_in_trash'    => __( 'No Represetatives found in Trash.', 'synergy-ma-trans' ),
            'featured_image'        => _x( 'Represetative Cover Image', 'Overrides the “Featured Image” phrase for this post type. Added in 4.3', 'synergy-ma-trans' ),
            'set_featured_image'    => _x( 'Set cover image', 'Overrides the “Set featured image” phrase for this post type. Added in 4.3', 'synergy-ma-trans' ),
            'remove_featured_image' => _x( 'Remove cover image', 'Overrides the “Remove featured image” phrase for this post type. Added in 4.3', 'synergy-ma-trans' ),
            'use_featured_image'    => _x( 'Use as cover image', 'Overrides the “Use as featured image” phrase for this post type. Added in 4.3', 'synergy-ma-trans' ),
            'archives'              => _x( 'Represetative archives', 'The post type archive label used in nav menus. Default “Post Archives”. Added in 4.4', 'synergy-ma-trans' ),
            'insert_into_item'      => _x( 'Insert into Represetative', 'Overrides the “Insert into post”/”Insert into page” phrase (used when inserting media into a post). Added in 4.4', 'synergy-ma-trans' ),
            'uploaded_to_this_item' => _x( 'Uploaded to this Represetative', 'Overrides the “Uploaded to this post”/”Uploaded to this page” phrase (used when viewing media attached to a post). Added in 4.4', 'synergy-ma-trans' ),
            'filter_items_list'     => _x( 'Filter Represetatives list', 'Screen reader text for the filter links heading on the post type listing screen. Default “Filter posts list”/”Filter pages list”. Added in 4.4', 'synergy-ma-trans' ),
            'items_list_navigation' => _x( 'Represetatives list navigation', 'Screen reader text for the pagination heading on the post type listing screen. Default “Posts list navigation”/”Pages list navigation”. Added in 4.4', 'synergy-ma-trans' ),
            'items_list'            => _x( 'Represetatives list', 'Screen reader text for the items list heading on the post type listing screen. Default “Posts list”/”Pages list”. Added in 4.4', 'synergy-ma-trans' ),
        );

        $args = array(
            'labels'             => $labels,
            'public'             => true,
            'publicly_queryable' => true,
            'show_ui'            => false,
            'show_in_menu'       => false,
            'taxonomies'         => array('post_tag'),
            'query_var'          => true,
            'rewrite'            => array( 'slug' => 'represetative' ),
            'capability_type'    => 'post',
            'has_archive'        => true,
            'hierarchical'       => false,
            'menu_position'      => 5,
            'supports'           => array( 'title', 'editor','author', 'post-formats', 'custom-fields', 'publicize' ),
        );

        register_post_type( 'represetative_type', $args );
        unregister_taxonomy_for_object_type( 'category', 'represetative_type' );
        flush_rewrite_rules();
    }
    function add_custom_meta_boxes_for_represetative(){
        //fields:
        /*
        represetative_breed
        represetative_name
        represetative_description
        represetative_initial_weight
        represetative_initial_count
        represetative_total_feed_weight
        represetative_total_weight
        represetative_casualties_count
        represetative_casualties_weight
        represetative_last_age
        represetative_parent_age
        represetative_parent_name
        represetative_start_date
        represetative_status
        */
        add_meta_box(
            'represetative_breed',
            'Represetative breed',
            'represetative_breed_box_html',
            'represetative_type',                            // Post type
            'side'
        );

        add_meta_box(
            'represetative_start_date',
            'Represetative Start Date',
            'represetative_start_date_box_html',
            'represetative_type',                            // Post type
            'side'
        );
        add_meta_box(
            'represetative_name',
            'Represetative Name',
            'represetative_name_box_html',
            'represetative_type',                            // Post type
            'side'
        );
        add_meta_box(
            'represetative_description',
            'Description',
            'represetative_description_box_html',
            'represetative_type',                            // Post type
            'side'
        );
        add_meta_box(
            'represetative_initial_weight',
            'Represetative Initial Weight',
            'represetative_initial_weight_box_html',
            'represetative_type',                            // Post type
            'side'
        );
        add_meta_box(
            'represetative_initial_count',
            'Represetative Initial Count',
            'represetative_initial_count_box_html',
            'represetative_type',                            // Post type
            'side'
        );
        add_meta_box(
            'represetative_total_feed_weight',
            'Represetative Total Feed Weight',
            'represetative_total_feed_weight_box_html',
            'represetative_type',                            // Post type
            'side'
        );

        add_meta_box(
            'represetative_total_weight',
            'Represetative Total Weight',
            'represetative_total_weight_box_html',
            'represetative_type',                            // Post type
            'side'
        );

        add_meta_box(
            'represetative_casualties_count',
            'Represetative Casualties Count',
            'represetative_casualties_count_box_html',
            'represetative_type',                            // Post type
            'side'
        );

        add_meta_box(
            'represetative_casualties_weight',
            'Represetative Casualties Weight',
            'represetative_casualties_weight_box_html',
            'represetative_type',                            // Post type
            'side'
        );

        add_meta_box(
            'represetative_last_age',
            'Represetative Last Age',
            'represetative_last_age_box_html',
            'represetative_type',                            // Post type
            'side'
        );

        add_meta_box(
            'represetative_parent_age',
            'Represetative Parent Age',
            'represetative_parent_age_box_html',
            'represetative_type',                            // Post type
            'side'
        );

        add_meta_box(
            'represetative_parent_name',
            'Represetative Parent Name',
            'represetative_parent_name_box_html',
            'represetative_type',                            // Post type
            'side'
        );

        add_meta_box(
            'represetative_kill_age',
            'Represetative Kill Age',
            'represetative_kill_age_box_html',
            'represetative_type',                            // Post type
            'side'
        );
        add_meta_box(
            'represetative_status',
            'Represetative Status',
            'represetative_status_box_html',
            'represetative_type',                            // Post type
            'side'
        );
        add_meta_box(
            'represetative_feeds',
            'Represetative Feeds',
            'represetative_feeds_box_html',
            'represetative_type',                            // Post type
            'side'
        );


    }


    function represetative_breed_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_breed', true);
        ?>
        <input name="synergy-represetative[breed]" id="represetative_breed_field" class="postbox" value="<?php echo $value ?>" />
        <?php
    }

    function represetative_name_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_name', true);
        ?>
        <input name="synergy-represetative[name]" id="represetative_name_field" class="postbox" value="<?php echo $value ?>" />
        <?php
    }

    function represetative_description_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_description', true);
        ?>
        <input name="synergy-represetative[description]" id="represetative_description_field" class="postbox" value="<?php echo $value ?>" />
        <?php
    }

    function represetative_initial_weight_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_initial_weight', true);
        ?>
        <input name="synergy-represetative[initial-weight]" id="represetative_initial_weight_field" class="postbox" value="<?php echo $value ?>" />
        <?php
    }

    function represetative_initial_count_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_initial_count', true);
        ?>
        <input name="synergy-represetative[initial-count]" id="represetative_initial_count_field" class="postbox" value="<?php echo $value ?>" />
        <?php
    }

    function represetative_total_feed_weight_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_total_feed_weight', true);
        ?>
        <input name="synergy-represetative[total-feed-weight]" id="represetative_total_feed_weight_field" class="postbox" value="<?php echo $value ?>" />
        <?php
    }

    function represetative_total_weight_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_total_weight', true);
        ?>
        <input name="synergy-represetative[total-weight]" id="represetative_total_weight_field" class="postbox" value="<?php echo $value ?>" />
        <?php
    }

    function represetative_casualties_count_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_casualties_count', true);
        ?>
        <input name="synergy-represetative[casualties-count]" id="represetative_casualties_count_field" class="postbox" value="<?php echo $value ?>" />
        <?php
    }

    function represetative_casualties_weight_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_casualties_weight', true);
        ?>
        <input name="synergy-represetative[casualties-weight]" id="represetative_casualties_weight_field" class="postbox" value="<?php echo $value ?>" />
        <?php
    }

    function represetative_last_age_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_last_age', true);
        ?>
        <input name="synergy-represetative[last-age]" id="represetative_last_age_field" class="postbox" value="<?php echo $value ?>" />
        <?php
    }

    function represetative_parent_age_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_parent_age', true);
        ?>
        <input name="synergy-represetative[parent-age]" id="represetative_parent_age_field" class="postbox" value="<?php echo $value ?>" />
        <?php
    }

    function represetative_parent_name_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_parent_name', true);
        ?>
        <input name="synergy-represetative[parent-name]" id="represetative_parent_name_field" class="postbox" value="<?php echo $value ?>" />
        <?php
    }

    function represetative_start_date_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_start_date', true);
        ?>
        <input name="synergy-represetative[start-date]" id="represetative_start_date_field" class="postbox" value="<?php echo $value ?>" />
        <?php
    }

    function represetative_kill_age_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_kill_age', true);
        ?>
        <input name="synergy-represetative[kill-age]" id="represetative_kill_age_field" class="postbox" value="<?php echo $value ?>" />
        <?php
    }

    function represetative_feeds_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_feeds', true);
        ?>
        <input name="synergy-represetative[feeds]" id="represetative_feeds_field" class="postbox" value="<?php echo $value ?>" />
        <?php
    }

    function represetative_status_box_html( $post ) {
        $value = get_post_meta($post->ID, 'represetative_status', true);
        ?>
        <input name="synergy-represetative[status]" id="represetative_status_field" class="postbox" value="<?php echo $value ?>" />
        <?php
    }


    function save_represetative_meta_data($post_id){

//        if(array_key_exists('synergy-represetative[breed]', $_POST)){
//            update_post_meta(
//                $post_id,
//                'represetative_breed',
//                $_POST['synergy-represetative']['breed']
//
//            );
//        }

    }
    function represetative_submit_notice(){
        global $pagenow;
        if ( $pagenow == 'admin.php' && $_GET['page'] == 'synergy-represetative' && isset($_GET['status']) && $_GET['status'] == 'success' ) {
            echo '<div class="notice notice-success is-dismissible">
             <p>'.__('Your data saved! :)', 'synergy-ma-trans').'</p>
         </div>';
        }
    }

    function represetative_submit_error_notice(){
        global $pagenow;
        if ( $pagenow == 'admin.php' && $_GET['page'] == 'synergy-represetative' && isset($_GET['status']) && $_GET['status'] == 'error' ) {
            echo '<div class="notice notice-error is-dismissible">
             <p>'.__('Your data has errors', 'synergy-ma-trans').'! :(</p>
         </div>';
        }
    }

    function represetative_submit(){

        global $wpdb,$userdata;
        //var_dump($_POST);wp_die();
        if(isset($_POST['synergy-represetative']['id'])){
            $form_url = wc_get_page_permalink('myaccount').'/calculator/?action=edit&did='.$_POST['synergy-represetative']['id'];
        }else{
            $form_url = wc_get_page_permalink('myaccount').'/calculator/?action=new';
        }
        $pageid = wc_get_page_id( 'myaccount' );

        //var_dump($success_form_url);wp_die();
        $status = '';
        //var_dump($_POST);wp_die();
        if(isset($_POST['synergy-represetative']['id'])) {
            if (!isset($_POST['synergy_edit_represetative_nonce']) && !wp_verify_nonce($_POST['synergy_edit_represetative_nonce'], 'synergy_edit_represetative_nonce')) {
                $status = 'error';
                wp_safe_redirect(
                    esc_url_raw(
                        add_query_arg('status', $status, $form_url)
                    )
                );
                exit();
            }
        }else{
            if (!isset($_POST['synergy_new_represetative_nonce']) && !wp_verify_nonce($_POST['synergy_new_represetative_nonce'], 'synergy_new_represetative_nonce')) {
                $status = 'error';
                wp_safe_redirect(
                    esc_url_raw(
                        add_query_arg('status', $status, $form_url)
                    )
                );
                exit();
            }
        }
        if(isset($_POST['synergy-represetative']) && isset($_POST['synergy-represetative']['submit'])){
            //var_dump($_POST['synergy-represetative']);wp_die();

            $data = $_POST['synergy-represetative'];
            //var_dump($data);wp_die();
            if(is_string($data)) {
                parse_str($_POST['synergy-represetative'], $data);
            }

            $title = sanitize_text_field( $data['name'] );
            $content = sanitize_text_field( $data['description'] );
            //var_dump($data);die();
            if(isset($data['id'])){
                $wordpress_post = array(
                    'ID'           => $data['id'],
                    'post_title'   => $title,
                    'post_content' => $content,
                    'post_status'  => 'publish',
                    'post_type'    => 'represetative_type'
                );
                $postId = wp_update_post( $wordpress_post );
            }else{
                $wordpress_post = array(
                    'post_title'   => $title,
                    'post_content' => $content,
                    'post_status'  => 'publish',
                    'post_type'    => 'represetative_type'
                );
                $postId = wp_insert_post( $wordpress_post );
            }
            $success_form_url = wc_get_page_permalink('myaccount').'/calculator/?action=view&did='.$postId ;
                update_post_meta($postId, 'represetative_breed', sanitize_text_field( $data['breed'] ));
                update_post_meta($postId, 'represetative_name', $title);
                update_post_meta($postId, 'represetative_description',$content);
                update_post_meta($postId, 'represetative_initial_weight',sanitize_text_field( $data['initial-weight'] ));
                update_post_meta($postId, 'represetative_initial_count',sanitize_text_field( $data['initial-count'] ));
                update_post_meta($postId, 'represetative_parent_age',sanitize_text_field( $data['parent-age'] ));
                update_post_meta($postId, 'represetative_parent_name',sanitize_text_field( $data['parent-name'] ));
                update_post_meta($postId, 'represetative_start_date', sanitize_text_field( $data['start-date'] ));
                if(get_post_meta($postId, 'represetative_status', true) <> 2) {
                    update_post_meta($postId, 'represetative_status', 1);
                }


            // code
            $status = 'success';
            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg( 'status', $status, $success_form_url )
                )
            );
            exit();

        }
        $status = 'error';
        wp_safe_redirect(
            esc_url_raw(
                add_query_arg( 'status', $status, $form_url )
            )
        );
        exit();

    }

    function check_synergy_represetative( $status, $post ) {
        //var_dump($post);

        if(!isset($_POST['synergy-represetative']['name']) && !empty($_POST['synergy-represetative']['name']) && $_POST['synergy-represetative']['name'] == 'test'){
            return true;
        }

        return false;
    }

    function represetative_delete(){
        if( current_user_can( 'manage_options' ) ) {
            if (isset($_POST['synergy-represetative-delete']) && isset($_POST['synergy-represetative-delete']['id']) && is_numeric($_POST['synergy-represetative-delete']['id'])) {
                $id = $_POST['synergy-represetative-delete']['id'];
                global $wpdb;
                //delete all represetative items
                //compares:
                /*
                =
                !=
                >
                >=
                <
                <=
                LIKE
                NOT LIKE
                IN
                NOT IN
                BETWEEN
                NOT BETWEEN
                NOT EXISTS
                */
                $args = array(
                    'post_type' 		=> 'represetative_item_type',
                    'posts_per_page' 	=> -1,
                    'post_status'		=> 'publish',
                    'meta_query' => array(
                        'relation' => 'AND',
                        array(
                            'represetative_id'    => array(
                                'key' => 'represetative_id',
                                //'type'    => 'STRING',
                                //'compare' => 'EQUAL',
                                'value' => $id
                            ),
                        )
                    ),
                    'meta_key' => 'represetative_type'
                );
                $wp_query = new WP_Query($args);
                $represetativeItems = $wpdb->get_results($wp_query->request);
                foreach($represetativeItems as $represetativeItem){
                    $metas = get_post_meta($represetativeItem->ID);
                    foreach ($metas as $key => $val) {
                        delete_post_meta($represetativeItem->ID, $key);
                    }
                    //var_dump($metas);wp_die();

                    wp_delete_post($represetativeItem->ID);
                }

                //delete metas
                $metas = get_post_meta($id);
                foreach ($metas as $key => $val) {
                    delete_post_meta($id, $key);
                }

                //var_dump($metas);wp_die();

                wp_delete_post($id);
            }

            $success_form_url = wc_get_page_permalink('myaccount').'/calculator/?action=list' ;
            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg('status', 'success', $success_form_url)
                )
            );
        }
        exit();

    }

    function representative_verify_delete(){
        $data = $_POST;
        $files = $_FILES;
        var_dump($data);
        var_dump($files);
        wp_die();
        $support_title = !empty($_POST['supporttitle']) ?
            $_POST['supporttitle'] : 'Support Title';

        if (!function_exists('wp_handle_upload')) {
            require_once(ABSPATH . 'wp-admin/includes/file.php');
        }
        // echo $_FILES["upload"]["name"];
        $uploadedfile = $_FILES['file'];
        $upload_overrides = array('test_form' => false);
        $movefile = wp_handle_upload($uploadedfile, $upload_overrides);


        if ($movefile && !isset($movefile['error'])) {
            // echo $movefile['file'];
            // echo $movefile['url'];
            die( "File Upload Successfully");
        } else {
            /**
             * Error generated by _wp_handle_upload()
             * @see _wp_handle_upload() in wp-admin/includes/file.php
             */
            die($movefile['error']);
        }
        die();
    }

	
}


