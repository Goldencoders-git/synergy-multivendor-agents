<?php
namespace SMA;

class RepresentativeAjax {

    /**
     * Class constructor
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function __construct() {
        add_action("wp_ajax_process_represetative_status", [$this, "process_represetative_status"]);
        add_action("wp_ajax_process_represetative_request_status", [$this, "process_represetative_request_status"]);
        add_action("wp_ajax_change_customer_to_representative_request", [$this, "change_customer_to_representative_request"]);
        add_action("wp_ajax_change_representative_verify_status", [$this, "change_representative_verify_status"]);
        add_action("wp_ajax_synergy_dashboard", [$this, "get_synergy_dashboard_data"]);
    }

    /**
     * REP-AUTH-1 (Phase 1.5, step 4): shared authorization gate for the
     * representative admin-management AJAX handlers.
     *
     * These endpoints manage verification documents and representative
     * account state; they used to be fleshless (no capability check;
     * change_representative_verify_status additionally used a broken
     * `isset() && !wp_verify_nonce()` gate that let ANY present-but-invalid
     * nonce through). The admin screens that mint the nonce
     * (synergy_rep_admin_nonce_action) and enqueue representative.js all
     * require `manage_options`, so the AJAX contract must be exactly that:
     * logged-in + manage_options + valid nonce, checked BEFORE any
     * user-meta mutation.
     *
     * @param string $nonce Nonce value from the request (may be empty).
     * @return bool True when the request must be rejected.
     */
    private function deny_unauthorized_admin_request( string $nonce ): bool {
        if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
            return true;
        }
        if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'synergy_rep_admin_nonce_action' ) ) {
            return true;
        }
        return false;
    }

    function process_represetative_status(){

        // REP-AUTH-1: admin-only + CSRF gate before any state change.
        $rep_auth_nonce = isset( $_POST['nonce'] ) ? sanitize_key( wp_unslash( (string) $_POST['nonce'] ) ) : '';
        if ( $this->deny_unauthorized_admin_request( $rep_auth_nonce ) ) {
            die(json_encode(array(
                "status" => "error",
                'message' => __('Error occured','synergy-ma-trans')
            )));
        }

        if(isset($_POST['data'])){
            global $userdata, $wpdb, $CORE;
            $data = $_POST['data'];

            if($data){
                $user = get_user_by('ID', $data);
                if($this->check_represenrarive_verification($data)) {
                    $status = get_user_meta($data, 'synergy_enable_selling', true);
                    $new_status = $status == 'yes' ? 'no' : 'yes';
                    update_user_meta($data, 'synergy_enable_selling', $new_status);
                    $status = "success";
                    $message = $new_status == 'yes' ? $user->display_name . ' '. __('Activated successfully','synergy-ma-trans') : $user->display_name . ' '. __('Deactivated successfully','synergy-ma-trans');
                    $data = $new_status == 'yes' ? '<span class="badge text-bg-success">' . __('Active','synergy-ma-trans') . '</span>' : '<span class="badge text-bg-danger">' . __('Deactivated','synergy-ma-trans') . '</span>';
                }else{
                    $status = "verify";
                    $message =  $user->display_name . ' '. __('not verified','synergy-ma-trans');
                    $data = '';
                }
                // set a notice
            }
            // code
            die(json_encode(array(
                "status" => $status,
                'message' => $message,
                'data' => $data
                )
            ));

        }
        die(json_encode(array("status" => "error", 'message' => __('Error occured','synergy-ma-trans'))));

    }

    function change_representative_verify_status(){

        if(isset($_POST['data'])){
            $data = $_POST['data'];

                // REP-AUTH-1: replace the broken `isset() && !wp_verify_nonce()`
                // gate (which accepted any present-but-invalid nonce) with the
                // shared admin gate: logged-in + manage_options + valid
                // synergy_rep_admin_nonce_action nonce, BEFORE any mutation.
                $rep_auth_nonce = isset( $data['nonce'] ) ? sanitize_key( wp_unslash( (string) $data['nonce'] ) ) : '';
                if ( $this->deny_unauthorized_admin_request( $rep_auth_nonce ) ) {
                    die(json_encode(array("status" => "error", 'message' => __('Error occured','synergy-ma-trans'))));
                }
                // REP-AUTH-1: only the app-provisioned verification statuses may
                // be written (the admin UI sends exactly these values).
                $allowed_verify_statuses = array( 'approved', 'rejected', 'submitted' );
                $id = sanitize_text_field($data['id']);
                $status = sanitize_text_field($data['status']);
                $type = sanitize_text_field($data['type']);
                if ( ! in_array( $status, $allowed_verify_statuses, true ) ) {
                    die(json_encode(array("status" => "error", 'message' => __('Error occured','synergy-ma-trans'))));
                }
                if($type == 'personal') {
                    $meta = 'representative_personal_verify_status';
                }else{
                    $meta = 'representative_address_verify_status';
                }

                update_user_meta($id, $meta, $status);
                $bg = $status == 'approved' ? 'success' : ($status == 'rejected' ? 'danger' : 'warning');
                $status_text = $status == 'approved' ? 'Approved' : ($status == 'rejected' ? 'Rejected' : 'Submitted');
                $doc_status = '<p class="id_status w-100 text-center fs-6 bg-'. $bg .' bg-opacity-25 rounded mb-3">'. __(ucwords($status_text),'synergy-ma-trans') . '</p>';
                $id_verify = get_user_meta( $id, 'representative_personal_verify_status', true);
                $address_verify = get_user_meta( $id, 'representative_address_verify_status', true);
                if($id_verify == 'approved' && $address_verify == 'approved'){
                    $val = true;
                }else{
                    $val = false;
                }
                $user_status =  '<div class="request-status-field-'. $id . '">' . ($val == true ?
                        '<span class="badge text-bg-success">' .__('Approved','synergy-ma-trans') . '</span>' :
                        '<span class="badge text-bg-danger">' .__('Not Approved','synergy-ma-trans'). '</span>') . '</div>';

                $actions = $this->getActionsTemplate($id, $status, $type);
                $ajaxStatus = 'success';
                // code
                die(json_encode(array(
                        "status" => $ajaxStatus,
                        'data' => [
                            "doc_status" => $doc_status,
                            'user_status' => $user_status,
                            'actions' => $actions,
                        ]
                    )
                ));

            }
        die(json_encode(array(
            "status" => "error",
            'message' => __('Error occured','synergy-ma-trans')
        )));

    }

    function check_represenrarive_verification($id){
        $user = get_user_by('ID', $id);
        $id_verify = get_user_meta($id, 'representative_id_verify_status', true);
        $address_verify = get_user_meta($id, 'representative_address_verify_status', true);
        $company_verify = get_user_meta($id, 'representative_company_verify_status', true);
        if($id_verify == 'verified' && $address_verify == 'verified' && $company_verify == 'verified'){
            return true;
        }
        return false;
    }

    function process_represetative_request_status(){

        // REP-AUTH-1: admin-only + CSRF gate before any state change.
        $rep_auth_nonce = isset( $_POST['nonce'] ) ? sanitize_key( wp_unslash( (string) $_POST['nonce'] ) ) : '';
        if ( $this->deny_unauthorized_admin_request( $rep_auth_nonce ) ) {
            die(json_encode(array(
                "status" => "error",
                'message' => __('Error occured','synergy-ma-trans')
            )));
        }

        if(isset($_POST['data'])){
            global $userdata, $wpdb, $CORE;
            $data = $_POST['data'];

            if($data){
                $user = get_user_by('ID', $data);
                $status = get_user_meta($data, 'representative_docs_approve', true);
                $new_status = $status == 0 ? 1 : 0;
                update_user_meta($data, 'representative_docs_approve', $new_status);
                // set a notice
            }
            // code
            die(json_encode(array("status" => "success", 'data' => $new_status == 1 ?
                '<span class="badge text-bg-success">' . __('Approved','synergy-ma-trans') . '</span>' :
                '<span class="badge text-bg-danger">' . __('Not Approved','synergy-ma-trans') . '</span>' )));

        }
        die(json_encode(array("status" => "error")));

    }

    /**
     * Convert a user account into a representative account.
     *
     * D5 (Phase 1.1): proper wp_send_json semantics with explicit HTTP
     * statuses (401/403/400) and a success payload the client must check
     * (`success === true` wrapping `data.html`) - a success is never signaled
     * implicitly by silently echoing HTML or falling through.
     *
     * D11 (Phase 1.1): the target is resolved strictly. Self-service is the
     * default; converting any other account requires the edit_user meta
     * capability on that target, which WordPress maps to edit_users for other
     * accounts (administrators/super admins), while shop managers - who lack
     * edit_users - are denied. Self-targeting always succeeds for the
     * logged-in user because WordPress allows edit_user on oneself.
     */
    function change_customer_to_representative_request()
    {
        // Only authenticated users proceed.
        if ( ! is_user_logged_in() ) {
            wp_send_json_error( array( 'message' => __( 'You must be logged in.', 'synergy-ma-trans' ) ), 401 );
        }

        // CSRF protection for the conversion request.
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'synergy_become_representative_request' ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed. Please reload the page and try again.', 'synergy-ma-trans' ) ), 403 );
        }

        // Strict target resolution: only digit strings are accepted as IDs;
        // array or object input can never refer to a user list here.
        $requested_id = 0;
        if ( isset( $_POST['data'] ) && ! is_array( $_POST['data'] ) && ! is_object( $_POST['data'] ) ) {
            $raw = trim( (string) wp_unslash( $_POST['data'] ) );
            if ( '' !== $raw && ctype_digit( $raw ) ) {
                $requested_id = (int) $raw;
            }
        }

        $current_user_id = get_current_user_id();
        $target_id       = $requested_id > 0 ? $requested_id : $current_user_id;

        // Object-level authorization: converting another account requires
        // edit_user on that exact target.
        if ( $target_id !== $current_user_id && ! current_user_can( 'edit_user', $target_id ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to manage this account.', 'synergy-ma-trans' ) ), 403 );
        }

        $user = get_user_by( 'ID', $target_id );
        if ( ! $user ) {
            wp_send_json_error( array( 'message' => __( 'Invalid user.', 'synergy-ma-trans' ) ), 400 );
        }

        synergy_user_update_to_representative( $user );
        ob_start();
        include SYNERGY_REPRESENTATIVE_VIEWS . '/account/became-a-representative-section.php';
        $html = ob_get_contents();
        ob_end_clean();

        wp_send_json_success( array( 'html' => $html ) );
    }

    function getActionsTemplate($id, $status, $type) {
        ob_start();
        include SYNERGY_REPRESENTATIVE_VIEWS.'/admin/representative_admin_verify_actions.php';
        $var = ob_get_contents();
        ob_end_clean();
        return $var;
    }

    function get_synergy_dashboard_data() {
        global $wpdb, $CORE;
        $tarikh = new Tarikh();
        $data = [
            'user_id' => get_current_user_id(),
            'message' => __('Welcome to Synergy App','synergy-ma-trans') . ' ' . $tarikh->tarikhshamsi('Y-m-d H:i:s', date('Y-m-d H:i:s')),
            'contracts' => [
                [
                    'title' => 'Contract Management 1',
                    'date' => $tarikh->tarikhshamsi('r', date('Y-m-d H:i:s')),
                    'startShamsi' => $tarikh->tarikhshamsi('r', date('Y-m-d H:i:s')),
                    'endShamsi' => $tarikh->tarikhshamsi('r', date('Y-m-d H:i:s')),
                    'updatedAtShamsi' => $tarikh->tarikhshamsi('r', date('Y-m-d H:i:s')),
                    'status' => __('Pending','synergy-ma-trans'),
                    'statusId' => 1,
                    'description' => __('Please complete your request and send your documents','synergy-ma-trans'). ' 1',
                    'contractAmount' => 1500,
                    'contractDateShamsi' => $tarikh->tarikhshamsi('r', date('Y-m-d H:i:s')),
                    'completion' => '70',
                ],
                [
                    'title' => 'Contract Management  2',
                    'date' => $tarikh->tarikhshamsi('r', date('Y-m-d H:i:s')),
                    'startShamsi' => $tarikh->tarikhshamsi('r', date('Y-m-d H:i:s')),
                    'endShamsi' => $tarikh->tarikhshamsi('r', date('Y-m-d H:i:s')),
                    'updatedAtShamsi' => $tarikh->tarikhshamsi('r', date('Y-m-d H:i:s')),
                    'status' => __('Approved','synergy-ma-trans'),
                    'statusId' => 2,
                    'description' => __('Please complete your request and send your documents','synergy-ma-trans'). ' 2',
                    'contractAmount' => 2500,
                    'contractDateShamsi' => $tarikh->tarikhshamsi('r', date('Y-m-d H:i:s')),
                    'completion' => '70',
                ],
                [
                    'title' => 'Contract Management  3',
                    'date' => $tarikh->tarikhshamsi('r', date('Y-m-d H:i:s')),
                    'startShamsi' => $tarikh->tarikhshamsi('r', date('Y-m-d H:i:s')),
                    'endShamsi' => $tarikh->tarikhshamsi('r', date('Y-m-d H:i:s')),
                    'updatedAtShamsi' => $tarikh->tarikhshamsi('r', date('Y-m-d H:i:s')),
                    'status' => __('Rejected','synergy-ma-trans'),
                    'statusId' => 3,
                    'description' => __('Please complete your request and send your documents','synergy-ma-trans'). ' 3',
                    'contractAmount' => 3500,
                    'contractDateShamsi' => $tarikh->tarikhshamsi('r', date('Y-m-d H:i:s')),
                    'completion' => '70',
                ],
            ],
        ];
        // code
        $res = json_encode(array("status" => "success", 'data' => $data));
        die($res);
    }
}
