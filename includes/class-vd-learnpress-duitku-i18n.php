<?php

// I18n: memuat textdomain agar string plugin bisa diterjemahkan.
class VD_Learnpress_Duitku_i18n {
    public function load_plugin_textdomain() {
        load_plugin_textdomain(
            'vd-learn-press-duitku',
            false,
            dirname(plugin_basename(__FILE__)) . '/../languages/'
        );
    }
}
