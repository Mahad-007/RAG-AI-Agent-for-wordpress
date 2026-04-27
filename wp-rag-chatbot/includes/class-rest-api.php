<?php
/**
 * REST API — all endpoints for the chatbot
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_RAG_REST_API {

    private $namespace = 'rag-chatbot/v1';

    /**
     * Register all REST routes
     */
    public function register_routes() {
        // Public: Chat endpoint
        register_rest_route($this->namespace, '/chat', [
            'methods'             => 'POST',
            'callback'            => [$this, 'handle_chat'],
            'permission_callback' => '__return_true',
        ]);

        // Public: Submit lead
        register_rest_route($this->namespace, '/lead', [
            'methods'             => 'POST',
            'callback'            => [$this, 'handle_lead'],
            'permission_callback' => '__return_true',
        ]);

        // Admin: Get leads
        register_rest_route($this->namespace, '/leads', [
            'methods'             => 'GET',
            'callback'            => [$this, 'get_leads'],
            'permission_callback' => [$this, 'admin_permission_check'],
        ]);

        // Admin: Delete lead
        register_rest_route($this->namespace, '/leads/(?P<id>\d+)', [
            'methods'             => 'DELETE',
            'callback'            => [$this, 'delete_lead'],
            'permission_callback' => [$this, 'admin_permission_check'],
        ]);

        // Admin: Documents (upload + list)
        register_rest_route($this->namespace, '/documents', [
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'upload_document'],
                'permission_callback' => [$this, 'admin_permission_check'],
            ],
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'get_documents'],
                'permission_callback' => [$this, 'admin_permission_check'],
            ],
        ]);

        // Admin: Delete document
        register_rest_route($this->namespace, '/documents/(?P<id>\d+)', [
            'methods'             => 'DELETE',
            'callback'            => [$this, 'delete_document'],
            'permission_callback' => [$this, 'admin_permission_check'],
        ]);

        // Admin: Process document (generate embeddings)
        register_rest_route($this->namespace, '/documents/(?P<id>\d+)/process', [
            'methods'             => 'POST',
            'callback'            => [$this, 'process_document'],
            'permission_callback' => [$this, 'admin_permission_check'],
        ]);

        // Admin: Get conversations
        register_rest_route($this->namespace, '/conversations', [
            'methods'             => 'GET',
            'callback'            => [$this, 'get_conversations'],
            'permission_callback' => [$this, 'admin_permission_check'],
        ]);

        // Admin: Get conversation messages
        register_rest_route($this->namespace, '/conversations/(?P<id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [$this, 'get_conversation_messages'],
            'permission_callback' => [$this, 'admin_permission_check'],
        ]);

        // Admin: Get analytics
        register_rest_route($this->namespace, '/analytics', [
            'methods'             => 'GET',
            'callback'            => [$this, 'get_analytics'],
            'permission_callback' => [$this, 'admin_permission_check'],
        ]);

        // Admin: Save settings
        register_rest_route($this->namespace, '/settings', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'get_settings'],
                'permission_callback' => [$this, 'admin_permission_check'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'save_settings'],
                'permission_callback' => [$this, 'admin_permission_check'],
            ],
        ]);

        // Admin: Test API key
        register_rest_route($this->namespace, '/test-key', [
            'methods'             => 'POST',
            'callback'            => [$this, 'test_api_key'],
            'permission_callback' => [$this, 'admin_permission_check'],
        ]);

        // Admin: Site content sync
        register_rest_route($this->namespace, '/site-content/sync', [
            'methods'             => 'POST',
            'callback'            => [$this, 'sync_site_content'],
            'permission_callback' => [$this, 'admin_permission_check'],
        ]);

        // Admin: Site content status
        register_rest_route($this->namespace, '/site-content/status', [
            'methods'             => 'GET',
            'callback'            => [$this, 'get_site_content_status'],
            'permission_callback' => [$this, 'admin_permission_check'],
        ]);

        // Admin: Delete all site content
        register_rest_route($this->namespace, '/site-content', [
            'methods'             => 'DELETE',
            'callback'            => [$this, 'delete_site_content'],
            'permission_callback' => [$this, 'admin_permission_check'],
        ]);
    }

    /**
     * Admin permission check
     */
    public function admin_permission_check($request) {
        return current_user_can('manage_options');
    }

    /**
     * Handle chat messages
     */
    public function handle_chat($request) {
        $params = $request->get_json_params();
        $session_id = sanitize_text_field($params['session_id'] ?? '');
        $message = sanitize_textarea_field($params['message'] ?? '');

        if (empty($session_id) || empty($message)) {
            return new WP_REST_Response(['error' => 'Session ID and message are required'], 400);
        }

        // Validate session ID format (UUID v4)
        if (!preg_match('/^[a-f0-9\-]{36}$/i', $session_id)) {
            return new WP_REST_Response(['error' => 'Invalid session ID format'], 400);
        }

        $rag = new WP_RAG_Engine();
        $result = $rag->chat($session_id, $message);

        if (isset($result['error'])) {
            return new WP_REST_Response(['error' => $result['error']], 500);
        }

        return new WP_REST_Response($result, 200);
    }

    /**
     * Handle lead submission
     */
    public function handle_lead($request) {
        $params = $request->get_json_params();
        $session_id = sanitize_text_field($params['session_id'] ?? '');
        $phone = sanitize_text_field($params['phone'] ?? '');
        $name = sanitize_text_field($params['name'] ?? '');
        $email = sanitize_email($params['email'] ?? '');

        if (empty($session_id)) {
            return new WP_REST_Response(['error' => 'Session ID is required'], 400);
        }

        // Validate phone if provided
        if (!empty($phone)) {
            $clean_phone = preg_replace('/[^0-9]/', '', $phone);
            
            // NANP Validation: 10 digits
            if (strlen($clean_phone) !== 10) {
                return new WP_REST_Response(['error' => 'Please enter a valid 10-digit US phone number'], 400);
            }

            // NANP Validation: Area code (first digit) cannot be 0 or 1
            if ($clean_phone[0] === '0' || $clean_phone[0] === '1') {
                return new WP_REST_Response(['error' => 'Invalid area code. US phone numbers cannot start with 0 or 1.'], 400);
            }

            // NANP Validation: Exchange code (fourth digit) cannot be 0 or 1
            if ($clean_phone[3] === '0' || $clean_phone[3] === '1') {
                return new WP_REST_Response(['error' => 'Invalid exchange code. The digit after area code cannot be 0 or 1.'], 400);
            }
        }

        if (empty($phone) && empty($name) && empty($email)) {
            return new WP_REST_Response(['error' => 'At least one contact field is required'], 400);
        }

        $manager = new WP_RAG_Conversation_Manager();
        $lead_id = $manager->save_lead($session_id, $phone, $name, $email);

        if (!$lead_id) {
            return new WP_REST_Response(['error' => 'Failed to save contact information'], 500);
        }

        return new WP_REST_Response(['success' => true, 'lead_id' => $lead_id], 200);
    }

    /**
     * Get leads list
     */
    public function get_leads($request) {
        $page = intval($request->get_param('page') ?? 1);
        $per_page = intval($request->get_param('per_page') ?? 20);

        $manager = new WP_RAG_Conversation_Manager();
        return new WP_REST_Response($manager->get_leads($page, $per_page), 200);
    }

    /**
     * Delete a lead
     */
    public function delete_lead($request) {
        global $wpdb;
        $lead_id = intval($request['id']);

        $leads_table = $wpdb->prefix . 'rag_leads';

        $lead = $wpdb->get_row(
            $wpdb->prepare("SELECT id FROM $leads_table WHERE id = %d", $lead_id)
        );

        if (!$lead) {
            return new WP_REST_Response(['error' => 'Lead not found'], 404);
        }

        $wpdb->delete($leads_table, ['id' => $lead_id], ['%d']);

        return new WP_REST_Response(['success' => true], 200);
    }

    /**
     * Upload and process a document
     */
    public function upload_document($request) {
        global $wpdb;

        $files = $request->get_file_params();

        if (empty($files['document'])) {
            return new WP_REST_Response(['error' => 'No document file uploaded'], 400);
        }

        $file = $files['document'];

        // Validate file type
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'docx') {
            return new WP_REST_Response(['error' => 'Only DOCX files are supported'], 400);
        }

        // Validate file size (max 50MB)
        if ($file['size'] > 50 * 1024 * 1024) {
            return new WP_REST_Response(['error' => 'File size exceeds 50MB limit'], 400);
        }

        // Use WordPress upload handling
        if (!function_exists('wp_handle_upload')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        $upload = wp_handle_upload($file, [
            'test_form' => false,
            'mimes'     => ['docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        ]);

        if (isset($upload['error'])) {
            return new WP_REST_Response(['error' => $upload['error']], 500);
        }

        // Store document record
        $docs_table = $wpdb->prefix . 'rag_documents';
        $title = pathinfo($file['name'], PATHINFO_FILENAME);
        $title = str_replace(['-', '_'], ' ', $title);
        $title = ucwords($title);

        $wpdb->insert(
            $docs_table,
            [
                'title'     => $title,
                'filename'  => $file['name'],
                'file_path' => $upload['file'],
                'file_size' => $file['size'],
                'status'    => 'pending',
                'source'    => 'upload',
                'source_id' => null,
            ],
            ['%s', '%s', '%s', '%d', '%s', '%s', '%s']
        );

        $document_id = $wpdb->insert_id;

        // Process the document (extract text + chunk)
        $processor = new WP_RAG_Document_Processor();
        $result = $processor->process($upload['file'], $document_id);

        if (!$result['success']) {
            $wpdb->update(
                $docs_table,
                ['status' => 'error', 'error_message' => $result['error']],
                ['id' => $document_id],
                ['%s', '%s'],
                ['%d']
            );
            return new WP_REST_Response([
                'error'       => $result['error'],
                'document_id' => $document_id,
            ], 500);
        }

        // Generate embeddings
        $embedding_engine = new WP_RAG_Embedding_Engine();
        $embed_result = $embedding_engine->embed_document($document_id);

        if (!$embed_result['success']) {
            return new WP_REST_Response([
                'document_id' => $document_id,
                'chunks'      => $result['chunks'],
                'status'      => 'chunked',
                'warning'     => 'Document processed but embedding failed: ' . ($embed_result['error'] ?? 'Unknown error'),
            ], 200);
        }

        return new WP_REST_Response([
            'success'     => true,
            'document_id' => $document_id,
            'chunks'      => $result['chunks'],
            'embedded'    => $embed_result['embedded'],
            'status'      => 'processed',
        ], 200);
    }

    /**
     * List documents
     */
    public function get_documents($request) {
        global $wpdb;
        $docs_table = $wpdb->prefix . 'rag_documents';

        $documents = $wpdb->get_results(
            "SELECT * FROM $docs_table ORDER BY created_at DESC",
            ARRAY_A
        );

        return new WP_REST_Response(['documents' => $documents], 200);
    }

    /**
     * Delete a document and its chunks
     */
    public function delete_document($request) {
        global $wpdb;
        $document_id = intval($request['id']);

        $docs_table = $wpdb->prefix . 'rag_documents';
        $chunks_table = $wpdb->prefix . 'rag_chunks';

        // Get document to delete file
        $doc = $wpdb->get_row(
            $wpdb->prepare("SELECT file_path FROM $docs_table WHERE id = %d", $document_id),
            ARRAY_A
        );

        if (!$doc) {
            return new WP_REST_Response(['error' => 'Document not found'], 404);
        }

        // Delete physical file
        if (!empty($doc['file_path']) && file_exists($doc['file_path'])) {
            wp_delete_file($doc['file_path']);
        }

        // Delete chunks
        $wpdb->delete($chunks_table, ['document_id' => $document_id], ['%d']);

        // Delete document record
        $wpdb->delete($docs_table, ['id' => $document_id], ['%d']);

        return new WP_REST_Response(['success' => true], 200);
    }

    /**
     * Process (embed) a document that was chunked but not embedded
     */
    public function process_document($request) {
        $document_id = intval($request['id']);

        $embedding_engine = new WP_RAG_Embedding_Engine();
        $result = $embedding_engine->embed_document($document_id);

        if (!$result['success']) {
            return new WP_REST_Response(['error' => $result['error']], 500);
        }

        return new WP_REST_Response([
            'success'  => true,
            'embedded' => $result['embedded'],
        ], 200);
    }

    /**
     * Get conversations
     */
    public function get_conversations($request) {
        $page = intval($request->get_param('page') ?? 1);
        $per_page = intval($request->get_param('per_page') ?? 20);

        $manager = new WP_RAG_Conversation_Manager();
        return new WP_REST_Response($manager->get_conversations($page, $per_page), 200);
    }

    /**
     * Get conversation messages
     */
    public function get_conversation_messages($request) {
        $conversation_id = intval($request['id']);

        $manager = new WP_RAG_Conversation_Manager();
        $messages = $manager->get_conversation_messages($conversation_id);

        return new WP_REST_Response(['messages' => $messages], 200);
    }

    /**
     * Get analytics
     */
    public function get_analytics($request) {
        $manager = new WP_RAG_Conversation_Manager();
        return new WP_REST_Response($manager->get_analytics(), 200);
    }

    /**
     * Save plugin settings
     */
    public function save_settings($request) {
        $params = $request->get_json_params();

        $allowed_settings = [
            'wp_rag_provider',
            'wp_rag_model',
            'wp_rag_embedding_model',
            'wp_rag_api_key_openai',
            'wp_rag_api_key_anthropic',
            'wp_rag_api_key_google',
            'wp_rag_api_key_openrouter',
            'wp_rag_company_phone',
            'wp_rag_widget_color',
            'wp_rag_widget_position',
            'wp_rag_widget_welcome',
            'wp_rag_bot_name',
            'wp_rag_lead_trigger',
            'wp_rag_auto_sync',
            'wp_rag_sync_post_types',
        ];

        foreach ($params as $key => $value) {
            if (in_array($key, $allowed_settings)) {
                if (strpos($key, 'api_key') !== false) {
                    // API keys: sanitize but allow special chars
                    update_option($key, sanitize_text_field($value));
                } elseif ($key === 'wp_rag_widget_color') {
                    update_option($key, sanitize_hex_color($value));
                } elseif ($key === 'wp_rag_lead_trigger') {
                    update_option($key, intval($value));
                } else {
                    update_option($key, sanitize_text_field($value));
                }
            }
        }

        return new WP_REST_Response(['success' => true], 200);
    }

    /**
     * Get current settings
     */
    public function get_settings($request) {
        // Get available models based on providers
        $openai = new WP_RAG_OpenAI_Provider('');
        $anthropic = new WP_RAG_Anthropic_Provider('');
        $google = new WP_RAG_Google_Provider('');
        $openrouter = new WP_RAG_OpenRouter_Provider('');

        return new WP_REST_Response([
            'settings' => [
                'provider'        => get_option('wp_rag_provider', 'openai'),
                'model'           => get_option('wp_rag_model', 'gpt-4o-mini'),
                'embedding_model' => get_option('wp_rag_embedding_model', 'text-embedding-3-small'),
                'api_key_openai'  => !empty(get_option('wp_rag_api_key_openai', '')) ? '••••••••' : '',
                'api_key_anthropic' => !empty(get_option('wp_rag_api_key_anthropic', '')) ? '••••••••' : '',
                'api_key_google'  => !empty(get_option('wp_rag_api_key_google', '')) ? '••••••••' : '',
                'api_key_openrouter' => !empty(get_option('wp_rag_api_key_openrouter', '')) ? '••••••••' : '',
                'company_phone'   => get_option('wp_rag_company_phone', ''),
                'widget_color'    => get_option('wp_rag_widget_color', '#6C63FF'),
                'widget_position' => get_option('wp_rag_widget_position', 'bottom-right'),
                'widget_welcome'  => get_option('wp_rag_widget_welcome', 'Hi there! 👋 How can I help you today?'),
                'bot_name'        => get_option('wp_rag_bot_name', 'AI Assistant'),
                'lead_trigger'    => get_option('wp_rag_lead_trigger', 3),
                'auto_sync'       => get_option('wp_rag_auto_sync', '0'),
                'sync_post_types' => get_option('wp_rag_sync_post_types', 'post,page'),
            ],
            'providers' => [
                'openai'    => [
                    'name'             => 'OpenAI',
                    'models'           => $openai->get_models(),
                    'embedding_models' => $openai->get_embedding_models(),
                    'key_field'        => 'openai',
                ],
                'anthropic' => [
                    'name'             => 'Anthropic',
                    'models'           => $anthropic->get_models(),
                    'embedding_models' => [],
                    'key_field'        => 'anthropic',
                ],
                'google'    => [
                    'name'             => 'Google Gemini',
                    'models'           => $google->get_models(),
                    'embedding_models' => $google->get_embedding_models(),
                    'key_field'        => 'google',
                ],
                'openrouter' => [
                    'name'             => 'OpenRouter',
                    'models'           => $openrouter->get_models(),
                    'embedding_models' => $openrouter->get_embedding_models(),
                    'key_field'        => 'openrouter',
                ],
            ],
        ], 200);
    }

    /**
     * Test API key by making a lightweight request
     */
    public function test_api_key($request) {
        $params = $request->get_json_params();
        $provider = sanitize_text_field($params['provider'] ?? '');
        $api_key = sanitize_text_field($params['api_key'] ?? '');

        // If no key passed, use the stored one
        if (empty($api_key)) {
            $api_key = get_option('wp_rag_api_key_' . $provider, '');
        }

        if (empty($api_key)) {
            return new WP_REST_Response(['success' => false, 'message' => 'No API key provided'], 400);
        }

        switch ($provider) {
            case 'openai':
                $test_provider = new WP_RAG_OpenAI_Provider($api_key);
                break;
            case 'anthropic':
                $test_provider = new WP_RAG_Anthropic_Provider($api_key);
                break;
            case 'google':
                $test_provider = new WP_RAG_Google_Provider($api_key);
                break;
            case 'openrouter':
                $test_provider = new WP_RAG_OpenRouter_Provider($api_key);
                break;
            default:
                return new WP_REST_Response(['success' => false, 'message' => 'Unknown provider'], 400);
        }

        // Test with a minimal chat request
        $models = $test_provider->get_models();
        if (!is_array($models) || empty($models)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'No models available for this provider',
            ], 200);
        }
        $model_keys = array_keys($models);
        $first_model = $model_keys[0];

        $result = $test_provider->chat(
            [['role' => 'user', 'content' => 'Say OK']],
            ['model' => $first_model, 'max_tokens' => 5]
        );

        if (isset($result['error'])) {
            return new WP_REST_Response([
                'success' => false,
                'message' => $result['error'],
            ], 200);
        }

        return new WP_REST_Response([
            'success' => true,
            'message' => 'API key is valid! Response: ' . substr($result['content'] ?? 'OK', 0, 50),
        ], 200);
    }

    /**
     * Trigger full site content sync
     */
    public function sync_site_content($request) {
        // Prevent concurrent syncs
        if (get_transient('wp_rag_sync_lock')) {
            return new WP_REST_Response(['error' => 'A sync is already in progress. Please wait.'], 409);
        }
        set_transient('wp_rag_sync_lock', true, 300);

        // Allow more time for large sites
        if (function_exists('set_time_limit')) {
            set_time_limit(300);
        }

        $processor = new WP_RAG_Site_Content_Processor();
        $result = $processor->sync_all();

        update_option('wp_rag_last_sync', current_time('mysql'));
        delete_transient('wp_rag_sync_lock');

        return new WP_REST_Response($result, 200);
    }

    /**
     * Get site content sync status
     */
    public function get_site_content_status($request) {
        $processor = new WP_RAG_Site_Content_Processor();
        return new WP_REST_Response($processor->get_sync_status(), 200);
    }

    /**
     * Delete all site-sourced content
     */
    public function delete_site_content($request) {
        global $wpdb;

        $docs_table = $wpdb->prefix . 'rag_documents';
        $chunks_table = $wpdb->prefix . 'rag_chunks';

        // Get all site-sourced document IDs
        $doc_ids = $wpdb->get_col(
            "SELECT id FROM $docs_table WHERE source != 'upload'"
        );

        if (empty($doc_ids)) {
            return new WP_REST_Response(['success' => true, 'deleted' => 0], 200);
        }

        // Delete chunks for all site-sourced documents
        $placeholders = implode(',', array_fill(0, count($doc_ids), '%d'));
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM $chunks_table WHERE document_id IN ($placeholders)",
                ...$doc_ids
            )
        );

        // Delete the documents
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM $docs_table WHERE id IN ($placeholders)",
                ...$doc_ids
            )
        );

        delete_option('wp_rag_last_sync');

        return new WP_REST_Response([
            'success' => true,
            'deleted' => count($doc_ids),
        ], 200);
    }
}
