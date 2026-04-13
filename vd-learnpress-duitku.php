<?php
/**
 * Plugin Name:     VD Duitku - LP
 * Description:     Plugin untuk menambahkan payment gateway duitku di plugin Learnpress.
 * Version:         1.0.0
 * Author:          Velocity
 */

// Bootstrap utama plugin: definisi konstanta, registrasi hook aktivasi/deaktivasi,
// lalu menjalankan kelas inti plugin.

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define constants
define('VD_LEARNPRESS_DUITKU_VERSION', '1.0.0');
define('VD_LEARNPRESS_DUITKU_DIR', plugin_dir_path(__FILE__));
define('VD_LEARNPRESS_DUITKU_URL', plugin_dir_url(__FILE__));

require_once VD_LEARNPRESS_DUITKU_DIR . 'includes/class-vd-learnpress-duitku-activator.php';
require_once VD_LEARNPRESS_DUITKU_DIR . 'includes/class-vd-learnpress-duitku-deactivator.php';
require_once VD_LEARNPRESS_DUITKU_DIR . 'includes/class-vd-learnpress-duitku.php';

register_activation_hook(__FILE__, array('VD_Learnpress_Duitku_Activator', 'activate'));
register_deactivation_hook(__FILE__, array('VD_Learnpress_Duitku_Deactivator', 'deactivate'));

function run_vd_learnpress_duitku() {
    $plugin = new VD_Learnpress_Duitku();
    $plugin->run();
}

run_vd_learnpress_duitku();
