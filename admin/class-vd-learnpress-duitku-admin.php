<?php

// Admin: tempat logic sisi dashboard (enqueue asset admin, halaman settings, dsb).
class VD_Learnpress_Duitku_Admin {
    protected $plugin_name;
    protected $version;

    public function __construct($plugin_name, $version) {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
    }

    public function enqueue_styles() {
        // Placeholder for admin styles.
    }

    public function enqueue_scripts() {
        // Placeholder for admin scripts.
    }
}
