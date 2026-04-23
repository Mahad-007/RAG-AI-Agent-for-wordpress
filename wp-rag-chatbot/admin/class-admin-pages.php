<?php
/**
 * Admin Pages — registers WordPress admin menu and renders pages
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_RAG_Admin_Pages {

    public function init() {
        add_action('admin_menu', [$this, 'add_menu_pages']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
    }

    /**
     * Register admin menu pages
     */
    public function add_menu_pages() {
        // Main menu
        add_menu_page(
            'RAG Chatbot',
            'RAG Chatbot',
            'manage_options',
            'wp-rag-chatbot',
            [$this, 'render_dashboard'],
            'dashicons-format-chat',
            30
        );

        // Submenu pages
        add_submenu_page(
            'wp-rag-chatbot',
            'Dashboard',
            'Dashboard',
            'manage_options',
            'wp-rag-chatbot',
            [$this, 'render_dashboard']
        );

        add_submenu_page(
            'wp-rag-chatbot',
            'Leads',
            'Leads',
            'manage_options',
            'wp-rag-leads',
            [$this, 'render_leads']
        );

        add_submenu_page(
            'wp-rag-chatbot',
            'Documents',
            'Documents',
            'manage_options',
            'wp-rag-documents',
            [$this, 'render_documents']
        );

        add_submenu_page(
            'wp-rag-chatbot',
            'Conversations',
            'Conversations',
            'manage_options',
            'wp-rag-conversations',
            [$this, 'render_conversations']
        );

        add_submenu_page(
            'wp-rag-chatbot',
            'Settings',
            'Settings',
            'manage_options',
            'wp-rag-settings',
            [$this, 'render_settings']
        );
    }

    /**
     * Enqueue admin CSS/JS
     */
    public function enqueue_admin_assets($hook) {
        // Only load on our pages
        if (strpos($hook, 'wp-rag') === false) {
            return;
        }

        wp_enqueue_style(
            'wp-rag-admin-style',
            WP_RAG_PLUGIN_URL . 'admin/css/admin-style.css',
            [],
            filemtime(WP_RAG_PLUGIN_DIR . 'admin/css/admin-style.css')
        );

        wp_enqueue_script(
            'wp-rag-admin-script',
            WP_RAG_PLUGIN_URL . 'admin/js/admin-script.js',
            ['jquery'],
            filemtime(WP_RAG_PLUGIN_DIR . 'admin/js/admin-script.js'),
            true
        );

        wp_localize_script('wp-rag-admin-script', 'wpRagAdmin', [
            'restUrl' => esc_url_raw(rest_url('rag-chatbot/v1/')),
            'nonce'   => wp_create_nonce('wp_rest'),
            'pluginUrl' => WP_RAG_PLUGIN_URL,
        ]);
    }

    public function render_dashboard() {
        include WP_RAG_PLUGIN_DIR . 'admin/views/dashboard.php';
    }

    public function render_leads() {
        include WP_RAG_PLUGIN_DIR . 'admin/views/leads.php';
    }

    public function render_documents() {
        include WP_RAG_PLUGIN_DIR . 'admin/views/documents.php';
    }

    public function render_conversations() {
        include WP_RAG_PLUGIN_DIR . 'admin/views/conversations.php';
    }

    public function render_settings() {
        include WP_RAG_PLUGIN_DIR . 'admin/views/settings.php';
    }
}
