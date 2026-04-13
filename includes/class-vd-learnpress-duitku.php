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
        $this->loader->add_action('learn-press/order/items-table-foot', $plugin_public, 'render_profile_pay_button', 10, 1);
        $this->loader->add_filter('learn-press/payment-successful-result', $this, 'filter_payment_successful_result', 10, 2);
        $this->loader->add_action('velocity_duitku_callback', $this, 'handle_duitku_callback', 10, 1);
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
        if (method_exists($order, 'get_status') && $order->get_status() === 'completed') {
            return;
        }
        if (method_exists($order, 'get_id') && (int) $order->get_id() !== $merchant_order_id) {
            return;
        }
        if (method_exists($order, 'get_payment_method') && $order->get_payment_method() !== 'duitku') {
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

        if ($order->get_payment_method() !== 'duitku') {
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
