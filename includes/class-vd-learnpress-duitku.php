<?php

// Kelas inti plugin: memuat dependency, i18n, dan mendaftarkan hook admin/public.
class VD_Learnpress_Duitku {
    protected $loader;
    protected $plugin_name;
    protected $version;
    protected $learnpress_active;
    // protected $velocity_addon_active;

    // Inisialisasi properti dan hook utama plugin.
    public function __construct() {
        $this->plugin_name = 'vd-learnpress-duitku';
        $this->version = defined('VD_LEARNPRESS_DUITKU_VERSION') ? VD_LEARNPRESS_DUITKU_VERSION : '1.0.0';
        $this->learnpress_active = $this->is_learnpress_active();
        // $this->velocity_addon_active = $this->is_velocity_addon_active();

        $this->load_dependencies();
        $this->set_locale();
        $this->define_admin_hooks();
        $this->define_public_hooks();
    }

    private function load_dependencies() {
        require_once VD_LEARNPRESS_DUITKU_DIR . 'includes/class-vd-learnpress-duitku-loader.php';
        require_once VD_LEARNPRESS_DUITKU_DIR . 'includes/class-vd-learnpress-duitku-i18n.php';
        require_once VD_LEARNPRESS_DUITKU_DIR . 'admin/class-vd-learnpress-duitku-admin.php';
        require_once VD_LEARNPRESS_DUITKU_DIR . 'public/class-vd-learnpress-duitku-public.php';

        $this->loader = new VD_Learnpress_Duitku_Loader();
    }

    // Daftarkan textdomain untuk terjemahan.
    private function set_locale() {
        $plugin_i18n = new VD_Learnpress_Duitku_i18n();
        $this->loader->add_action('plugins_loaded', $plugin_i18n, 'load_plugin_textdomain');
    }

    // Hook untuk area admin (enqueue asset + notice + register gateway).
    private function define_admin_hooks() {
        $plugin_admin = new VD_Learnpress_Duitku_Admin($this->plugin_name, $this->version);

        $this->loader->add_action('admin_enqueue_scripts', $plugin_admin, 'enqueue_styles');
        $this->loader->add_action('admin_enqueue_scripts', $plugin_admin, 'enqueue_scripts');
        $this->loader->add_action('admin_notices', $this, 'admin_notice_learnpress_inactive');
        $this->loader->add_action('admin_notices', $this, 'admin_notice_velocity_addon_inactive');
        $this->loader->add_action('plugins_loaded', $this, 'maybe_register_gateway', 20);
    }

    // Hook untuk area publik.
    private function define_public_hooks() {
        $plugin_public = new VD_Learnpress_Duitku_Public($this->plugin_name, $this->version);

        $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_styles');
        $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_scripts');
        $this->loader->add_action('rest_api_init', $this, 'register_rest_routes');
        $this->loader->add_action('learn-press/order/items-table-foot', $plugin_public, 'render_profile_pay_button', 10, 1);
        $this->loader->add_filter('learn-press/payment-successful-result', $this, 'filter_payment_successful_result', 10, 2);
        $this->loader->add_action('velocity_duitku_callback', $this, 'handle_duitku_callback', 10, 1);
    }

    public function register_rest_routes() {
        register_rest_route('vd-lp-duitku/v1', '/redirect-target', array(
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'handle_redirect_target'),
            'permission_callback' => array($this, 'can_access_redirect_target'),
            'args'                => array(
                'duitku_reference' => array(
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ),
            ),
        ));
    }

    public function can_access_redirect_target() {
        return true;
    }

    public function handle_redirect_target(WP_REST_Request $request) {
        $reference = (string) $request->get_param('duitku_reference');
        $log_context = array(
            'request_reference' => $reference,
            'current_user_id'   => (int) get_current_user_id(),
        );

        if (! $reference) {
            return $this->build_redirect_response(array(
                'ready'  => false,
                'reason' => 'invalid_reference',
            ), 400, $log_context);
        }

        $order_id = $this->find_order_id_by_reference($reference);
        $log_context['order_id'] = (int) $order_id;
        if (! $order_id) {
            return $this->build_redirect_response(array(
                'ready'  => false,
                'reason' => 'order_not_found',
            ), 404, $log_context);
        }

        $order = learn_press_get_order($order_id);
        if (! $order) {
            return $this->build_redirect_response(array(
                'ready'  => false,
                'reason' => 'order_not_found',
            ), 404, $log_context);
        }

        $current_user_id = (int) get_current_user_id();
        $is_admin = class_exists('\LearnPress\Models\UserModel')
            ? current_user_can(\LearnPress\Models\UserModel::ROLE_ADMINISTRATOR)
            : current_user_can('administrator');

        $order_user_id = $this->get_order_user_id($order);
        $log_context['order_user_id'] = $order_user_id;
        if (! $is_admin && $order_user_id > 0 && $order_user_id !== $current_user_id) {
            return $this->build_redirect_response(array(
                'ready'  => false,
                'reason' => 'forbidden',
            ), 403, $log_context);
        }

        if ($this->get_order_payment_method($order) !== 'duitku') {
            return $this->build_redirect_response(array(
                'ready'  => false,
                'reason' => 'invalid_payment_method',
            ), 400, $log_context);
        }

        $course_id = $this->get_first_course_id_from_order($order);
        $log_context['course_id'] = (int) $course_id;
        $lesson_url = '';
        $lesson_id = 0;
        if ($course_id) {
            $lesson_url = $this->get_first_lesson_url_from_course($course_id, $lesson_id);
        }
        $log_context['lesson_id'] = (int) $lesson_id;
        if (! $lesson_url) {
            $lesson_url = $course_id ? get_permalink($course_id) : '';
        }

        if (! $lesson_url) {
            $lesson_url = home_url('/courses/');
        }
        $log_context['redirect_url'] = esc_url_raw($lesson_url);
        $log_context['order_status'] = $this->get_order_status($order);

        if ($this->get_order_status($order) !== 'completed') {
            return $this->build_redirect_response(array(
                'ready'        => true,
                'redirect_url' => esc_url_raw($lesson_url),
                'reason'       => 'not_completed',
            ), 200, $log_context);
        }

        return $this->build_redirect_response(array(
            'ready'        => true,
            'redirect_url' => esc_url_raw($lesson_url),
        ), 200, $log_context);
    }

    private function build_redirect_response(array $payload, $status = 200, array $log_context = array()) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            $log_payload = array(
                'status'  => (int) $status,
                'payload' => $payload,
                'context' => $log_context,
            );
            error_log('[VD Duitku redirect-target] ' . wp_json_encode($log_payload));
        }

        return new WP_REST_Response($payload, (int) $status);
    }

    private function find_order_id_by_reference($reference) {
        global $wpdb;

        $reference = sanitize_text_field((string) $reference);
        if (! $reference) {
            return 0;
        }

        $order_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s ORDER BY meta_id DESC LIMIT 1",
            '_duitku_reference',
            $reference
        ));

        return $order_id > 0 ? $order_id : 0;
    }

    private function get_order_id($order) {
        if (! $order) {
            return 0;
        }

        if (method_exists($order, 'get_id')) {
            return (int) $order->get_id();
        }

        if (isset($order->id)) {
            return (int) $order->id;
        }

        return 0;
    }

    private function get_order_user_id($order) {
        if (! $order) {
            return 0;
        }

        if (method_exists($order, 'get_user_id')) {
            return (int) $order->get_user_id();
        }

        $order_id = $this->get_order_id($order);
        if ($order_id > 0) {
            return (int) get_post_meta($order_id, '_user_id', true);
        }

        return 0;
    }

    private function get_order_payment_method($order) {
        if (! $order) {
            return '';
        }

        if (method_exists($order, 'get_payment_method')) {
            return (string) $order->get_payment_method();
        }

        if (method_exists($order, 'get_data')) {
            $payment_method = (string) $order->get_data('payment_method', '');
            if ($payment_method) {
                return $payment_method;
            }
        }

        $order_id = $this->get_order_id($order);
        if ($order_id > 0) {
            return (string) get_post_meta($order_id, '_payment_method', true);
        }

        return '';
    }

    private function get_order_status($order) {
        if (! $order) {
            return '';
        }

        if (method_exists($order, 'get_status')) {
            return (string) $order->get_status();
        }

        $order_id = $this->get_order_id($order);
        if ($order_id > 0) {
            $post_status = get_post_status($order_id);
            if ($post_status) {
                return (string) str_replace('lp-', '', $post_status);
            }
        }

        return '';
    }

    private function get_first_course_id_from_order($order) {
        if (! $order || ! method_exists($order, 'get_items')) {
            return 0;
        }

        $items = $order->get_items();
        if (! is_array($items) || empty($items)) {
            return 0;
        }

        $course_post_type = defined('LP_COURSE_CPT') ? LP_COURSE_CPT : 'lp_course';

        foreach ($items as $item) {
            $candidate_ids = array();

            if (is_array($item)) {
                foreach (array('course_id', 'item_id', 'id') as $key) {
                    if (! empty($item[$key])) {
                        $candidate_ids[] = (int) $item[$key];
                    }
                }
            } elseif (is_object($item)) {
                if (method_exists($item, 'get_course_id')) {
                    $candidate_ids[] = (int) $item->get_course_id();
                }
                if (method_exists($item, 'get_item_id')) {
                    $candidate_ids[] = (int) $item->get_item_id();
                }
                if (method_exists($item, 'get_id')) {
                    $candidate_ids[] = (int) $item->get_id();
                }
                if (isset($item->course_id)) {
                    $candidate_ids[] = (int) $item->course_id;
                }
                if (isset($item->item_id)) {
                    $candidate_ids[] = (int) $item->item_id;
                }
                if (isset($item->id)) {
                    $candidate_ids[] = (int) $item->id;
                }
            }

            foreach ($candidate_ids as $candidate_id) {
                if ($candidate_id > 0 && get_post_type($candidate_id) === $course_post_type) {
                    return $candidate_id;
                }
            }
        }

        if (method_exists($order, 'get_id')) {
            $order_id = (int) $order->get_id();
            if ($order_id > 0) {
                $course_id_from_user_items = $this->get_course_id_from_user_items_table($order_id, $course_post_type);
                if ($course_id_from_user_items > 0) {
                    return $course_id_from_user_items;
                }
            }
        }

        return 0;
    }

    private function get_course_id_from_user_items_table($order_id, $course_post_type) {
        global $wpdb;

        $order_id = (int) $order_id;
        if ($order_id <= 0) {
            return 0;
        }

        $table_name = $wpdb->prefix . 'learnpress_user_items';
        $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name));
        if ($table_exists !== $table_name) {
            return 0;
        }

        $course_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT item_id FROM {$table_name} WHERE ref_id = %d AND item_type = %s ORDER BY user_item_id ASC LIMIT 1",
            $order_id,
            $course_post_type
        ));

        if ($course_id > 0 && get_post_type($course_id) === $course_post_type) {
            return $course_id;
        }

        return 0;
    }

    private function get_first_lesson_url_from_course($course_id, &$resolved_lesson_id = 0) {
        $resolved_lesson_id = 0;
        $course_id = (int) $course_id;
        if ($course_id <= 0 || ! function_exists('learn_press_get_course')) {
            return '';
        }

        $course = learn_press_get_course($course_id);
        if (! $course) {
            return '';
        }

        $item_candidates = array();

        if (method_exists($course, 'get_item_ids')) {
            $item_candidates = (array) $course->get_item_ids();
        }

        if (empty($item_candidates) && method_exists($course, 'get_curriculum_items')) {
            $item_candidates = (array) $course->get_curriculum_items();
        }

        $lesson_id = 0;
        $lesson_post_type = defined('LP_LESSON_CPT') ? LP_LESSON_CPT : 'lp_lesson';

        foreach ($item_candidates as $item) {
            $item_id = 0;

            if (is_numeric($item)) {
                $item_id = (int) $item;
            } elseif (is_array($item)) {
                if (! empty($item['id'])) {
                    $item_id = (int) $item['id'];
                } elseif (! empty($item['item_id'])) {
                    $item_id = (int) $item['item_id'];
                }
            } elseif (is_object($item)) {
                if (method_exists($item, 'get_id')) {
                    $item_id = (int) $item->get_id();
                } elseif (isset($item->ID)) {
                    $item_id = (int) $item->ID;
                } elseif (isset($item->id)) {
                    $item_id = (int) $item->id;
                }
            }

            if (! $item_id || get_post_type($item_id) !== $lesson_post_type) {
                continue;
            }

            if (get_post_status($item_id) !== 'publish') {
                continue;
            }

            $lesson_id = $item_id;
            break;
        }

        if (! $lesson_id) {
            return '';
        }
        $resolved_lesson_id = (int) $lesson_id;

        if (function_exists('learn_press_get_course_item_permalink')) {
            $lesson_url = learn_press_get_course_item_permalink($course_id, $lesson_id);
            if ($lesson_url) {
                return $lesson_url;
            }
        }

        return get_permalink($lesson_id);
    }

    // Deteksi cepat apakah LearnPress aktif.
    private function is_learnpress_active() {
        return class_exists('LearnPress') || class_exists('LP_Gateways') || defined('LP_PLUGIN_FILE');
    }

    // Deteksi apakah Velocity Addon aktif (class Duitku tersedia).
    private function is_velocity_addon_active() {
        // return class_exists('Velocity_Addons_Duitku');
        return class_exists('Velocity_Addons_Duitku') || defined('VELOCITY_ADDON_VERISION');
    }

    // Tampilkan notice jika LearnPress tidak aktif.
    public function admin_notice_learnpress_inactive() {
        if ($this->learnpress_active) {
            return;
        }

        echo '<div class="notice notice-error"><p>';
        echo esc_html__('VD Duitku - LP membutuhkan plugin LearnPress aktif untuk menampilkan gateway.', 'vd-learn-press-duitku');
        echo '</p></div>';
    }

    // Tampilkan notice jika Velocity Addon tidak aktif.
    public function admin_notice_velocity_addon_inactive() {
        // if ($this->velocity_addon_active) {
        if ($this->is_velocity_addon_active()) {
            return;
        }

        echo '<div class="notice notice-error"><p>';
        echo esc_html__('VD Duitku - LP membutuhkan Velocity Addon aktif untuk memproses pembayaran Duitku.', 'vd-learn-press-duitku');
        echo '</p></div>';
    }

    // Register gateway ke LearnPress jika aktif.
    public function maybe_register_gateway() {
        if (! $this->learnpress_active) {
            return;
        }
        // if (! $this->velocity_addon_active) {
        if (! $this->is_velocity_addon_active()) {
            return;
        }

        $gateway_file = VD_LEARNPRESS_DUITKU_DIR . 'includes/gateways/class-lp-gateway-duitku.php';
        if (!file_exists($gateway_file)) {
            $this->admin_notice_missing_gateway_file();
            return;
        }

        require_once $gateway_file;

        add_filter('learn_press_payment_method', array($this, 'add_gateway'));
        add_filter('learn-press/payment-methods', array($this, 'add_gateway'));
        // Gateway ditampilkan di frontend checkout (tidak disembunyikan).
    }

    // Tambahkan gateway ke daftar LearnPress.
    public function add_gateway($gateways) {
        $gateways['duitku'] = 'LP_Gateway_Duitku';

        return $gateways;
    }

    // Notice bila file gateway tidak ditemukan.
    public function admin_notice_missing_gateway_file() {
        if (!is_admin()) {
            return;
        }

        echo '<div class="notice notice-error"><p>';
        echo esc_html__('File gateway Duitku tidak ditemukan. Pastikan folder includes/gateways sudah terupload.', 'vd-learn-press-duitku');
        echo '</p></div>';
    }

    // Handle callback Duitku dari Velocity Addon dan update status order LearnPress.
    public function handle_duitku_callback($payload) {
        if (! $this->learnpress_active || ! $this->is_velocity_addon_active()) {
            return;
        }

        if (!is_array($payload)) {
            return;
        }

        $merchant_order_id = isset($payload['merchantOrderId']) ? absint($payload['merchantOrderId']) : 0;
        if (! $merchant_order_id) {
            return;
        }

        $order = learn_press_get_order($merchant_order_id);
        if (! $order) {
            return;
        }
        if ($this->get_order_status($order) === 'completed') {
            return;
        }
        if ($this->get_order_id($order) !== $merchant_order_id) {
            return;
        }
        if ($this->get_order_payment_method($order) !== 'duitku') {
            return;
        }

        $result_code = isset($payload['resultCode']) ? sanitize_text_field((string) $payload['resultCode']) : '';
        $reference = isset($payload['reference']) ? sanitize_text_field((string) $payload['reference']) : '';
        $payment_code = isset($payload['paymentCode']) ? sanitize_text_field((string) $payload['paymentCode']) : '';
        $amount = isset($payload['amount']) ? sanitize_text_field((string) $payload['amount']) : '';

        update_post_meta($merchant_order_id, '_duitku_callback_reference', $reference);
        update_post_meta($merchant_order_id, '_duitku_callback_payment_code', $payment_code);
        update_post_meta($merchant_order_id, '_duitku_callback_amount', $amount);
        update_post_meta($merchant_order_id, '_duitku_callback_result_code', $result_code);

        if ($result_code === '00') {
            $transaction_id = $reference ? $reference : $payment_code;
            $order->payment_complete($transaction_id);
            $order->add_note(__('Pembayaran Duitku sukses. Status diubah menjadi completed.', 'vd-learn-press-duitku'));
            return;
        }

        $order->add_note(sprintf(
            __('Callback Duitku diterima dengan resultCode %s. Status tetap pending.', 'vd-learn-press-duitku'),
            $result_code ? $result_code : '-'
        ));
    }

    public function filter_payment_successful_result($result, $order_id) {
        if (empty($order_id) || ! is_array($result)) {
            return $result;
        }

        $order = learn_press_get_order($order_id);
        if (! $order) {
            return $result;
        }

        if ($this->get_order_payment_method($order) !== 'duitku') {
            return $result;
        }

        if (empty($result['duitku_reference'])) {
            $reference = get_post_meta($order_id, '_duitku_reference', true);
            if ($reference) {
                $result['duitku_reference'] = $reference;
            }
        }

        return $result;
    }

    public function run() {
        $this->loader->run();
    }

    public function get_plugin_name() {
        return $this->plugin_name;
    }

    public function get_loader() {
        return $this->loader;
    }

    public function get_version() {
        return $this->version;
    }
}
