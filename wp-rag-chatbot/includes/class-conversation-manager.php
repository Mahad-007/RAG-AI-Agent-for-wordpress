<?php
/**
 * Conversation Manager — multi-turn conversation handling
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_RAG_Conversation_Manager {

    /**
     * Get or create a conversation by session ID
     */
    public function get_or_create($session_id) {
        global $wpdb;
        $table = $wpdb->prefix . 'rag_conversations';

        $conversation = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM $table WHERE session_id = %s", $session_id),
            ARRAY_A
        );

        if ($conversation) {
            return $conversation;
        }

        // Create new conversation
        $ip = $this->get_client_ip();
        $user_agent = isset($_SERVER['HTTP_USER_AGENT'])
            ? sanitize_text_field(substr($_SERVER['HTTP_USER_AGENT'], 0, 500))
            : '';

        $wpdb->insert(
            $table,
            [
                'session_id'  => $session_id,
                'ip_address'  => $ip,
                'user_agent'  => $user_agent,
                'created_at'  => current_time('mysql'),
            ],
            ['%s', '%s', '%s', '%s']
        );

        $id = $wpdb->insert_id;
        if (!$id) {
            return ['error' => 'Failed to create conversation'];
        }

        return [
            'id'            => $id,
            'session_id'    => $session_id,
            'message_count' => 0,
            'lead_asked'    => 0,
            'lead_id'       => null,
        ];
    }

    /**
     * Add a message to a conversation
     */
    public function add_message($conversation_id, $role, $content, $sources = null) {
        global $wpdb;

        $msg_table = $wpdb->prefix . 'rag_messages';
        $conv_table = $wpdb->prefix . 'rag_conversations';

        $wpdb->insert(
            $msg_table,
            [
                'conversation_id' => $conversation_id,
                'role'            => $role,
                'content'         => $content,
                'sources'         => $sources,
                'created_at'      => current_time('mysql'),
            ],
            ['%d', '%s', '%s', '%s', '%s']
        );

        // Update message count
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE $conv_table SET message_count = message_count + 1 WHERE id = %d",
                $conversation_id
            )
        );

        return $wpdb->insert_id;
    }

    /**
     * Get recent messages for conversation context
     */
    public function get_recent_messages($conversation_id, $limit = 10) {
        global $wpdb;
        $table = $wpdb->prefix . 'rag_messages';

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT role, content FROM $table WHERE conversation_id = %d ORDER BY created_at DESC LIMIT %d",
                $conversation_id,
                $limit
            ),
            ARRAY_A
        );
    }

    /**
     * Check if we should ask for lead information
     */
    public function should_ask_lead($conversation_id) {
        global $wpdb;
        $table = $wpdb->prefix . 'rag_conversations';

        $conversation = $wpdb->get_row(
            $wpdb->prepare("SELECT message_count, lead_asked, lead_id FROM $table WHERE id = %d", $conversation_id),
            ARRAY_A
        );

        if (!$conversation) {
            return false;
        }

        // Already captured lead or already asked
        if ($conversation['lead_id'] || $conversation['lead_asked']) {
            return false;
        }

        $trigger = intval(get_option('wp_rag_lead_trigger', 3));
        // Count user messages only (half of total since assistant replies to each)
        $user_msg_count = ceil($conversation['message_count'] / 2);

        if ($user_msg_count >= $trigger) {
            // Mark that we've asked
            $wpdb->update(
                $table,
                ['lead_asked' => 1],
                ['id' => $conversation_id],
                ['%d'],
                ['%d']
            );
            return true;
        }

        return false;
    }

    /**
     * Save lead information
     */
    public function save_lead($session_id, $phone = '', $name = '', $email = '') {
        global $wpdb;

        $conv_table = $wpdb->prefix . 'rag_conversations';
        $leads_table = $wpdb->prefix . 'rag_leads';

        // Get conversation
        $conversation = $wpdb->get_row(
            $wpdb->prepare("SELECT id FROM $conv_table WHERE session_id = %s", $session_id),
            ARRAY_A
        );

        $conversation_id = $conversation ? $conversation['id'] : null;

        // Insert lead
        $wpdb->insert(
            $leads_table,
            [
                'conversation_id' => $conversation_id,
                'session_id'      => $session_id,
                'phone'           => sanitize_text_field($phone),
                'name'            => sanitize_text_field($name),
                'email'           => sanitize_email($email),
                'ip_address'      => $this->get_client_ip(),
                'created_at'      => current_time('mysql'),
            ],
            ['%d', '%s', '%s', '%s', '%s', '%s', '%s']
        );

        $lead_id = $wpdb->insert_id;

        // Link lead to conversation
        if ($conversation_id && $lead_id) {
            $wpdb->update(
                $conv_table,
                ['lead_id' => $lead_id],
                ['id' => $conversation_id],
                ['%d'],
                ['%d']
            );
        }

        return $lead_id;
    }

    /**
     * Get all leads with pagination
     */
    public function get_leads($page = 1, $per_page = 20) {
        global $wpdb;
        $table = $wpdb->prefix . 'rag_leads';

        $offset = ($page - 1) * $per_page;

        $items = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $table ORDER BY created_at DESC LIMIT %d OFFSET %d",
                $per_page,
                $offset
            ),
            ARRAY_A
        );

        $total = $wpdb->get_var("SELECT COUNT(*) FROM $table");

        return [
            'items'    => $items,
            'total'    => intval($total),
            'page'     => $page,
            'per_page' => $per_page,
            'pages'    => ceil($total / $per_page),
        ];
    }

    /**
     * Get all conversations with pagination
     */
    public function get_conversations($page = 1, $per_page = 20) {
        global $wpdb;

        $conv_table = $wpdb->prefix . 'rag_conversations';
        $leads_table = $wpdb->prefix . 'rag_leads';
        $offset = ($page - 1) * $per_page;

        $items = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT c.*, l.phone, l.name, l.email
                 FROM $conv_table c
                 LEFT JOIN $leads_table l ON c.lead_id = l.id
                 ORDER BY c.updated_at DESC
                 LIMIT %d OFFSET %d",
                $per_page,
                $offset
            ),
            ARRAY_A
        );

        $total = $wpdb->get_var("SELECT COUNT(*) FROM $conv_table");

        return [
            'items'    => $items,
            'total'    => intval($total),
            'page'     => $page,
            'per_page' => $per_page,
            'pages'    => ceil($total / $per_page),
        ];
    }

    /**
     * Get all messages for a conversation
     */
    public function get_conversation_messages($conversation_id) {
        global $wpdb;
        $table = $wpdb->prefix . 'rag_messages';

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $table WHERE conversation_id = %d ORDER BY created_at ASC",
                $conversation_id
            ),
            ARRAY_A
        );
    }

    /**
     * Get analytics data
     */
    public function get_analytics() {
        global $wpdb;

        $conv_table = $wpdb->prefix . 'rag_conversations';
        $msg_table = $wpdb->prefix . 'rag_messages';
        $leads_table = $wpdb->prefix . 'rag_leads';
        $docs_table = $wpdb->prefix . 'rag_documents';

        $total_conversations = $wpdb->get_var("SELECT COUNT(*) FROM $conv_table");
        $total_messages = $wpdb->get_var("SELECT COUNT(*) FROM $msg_table");
        $total_leads = $wpdb->get_var("SELECT COUNT(*) FROM $leads_table");
        $total_documents = $wpdb->get_var("SELECT COUNT(*) FROM $docs_table WHERE status = 'processed'");

        // Conversations in last 7 days
        $recent_conversations = $wpdb->get_var(
            "SELECT COUNT(*) FROM $conv_table WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
        );

        // Leads in last 7 days
        $recent_leads = $wpdb->get_var(
            "SELECT COUNT(*) FROM $leads_table WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
        );

        // Conversations per day (last 7 days)
        $daily_conversations = $wpdb->get_results(
            "SELECT DATE(created_at) as date, COUNT(*) as count
             FROM $conv_table
             WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             GROUP BY DATE(created_at)
             ORDER BY date ASC",
            ARRAY_A
        );

        // Top queries (most common user messages)
        $top_queries = $wpdb->get_results(
            "SELECT content, COUNT(*) as count
             FROM $msg_table
             WHERE role = 'user'
             GROUP BY content
             ORDER BY count DESC
             LIMIT 10",
            ARRAY_A
        );

        return [
            'total_conversations'  => intval($total_conversations),
            'total_messages'       => intval($total_messages),
            'total_leads'          => intval($total_leads),
            'total_documents'      => intval($total_documents),
            'recent_conversations' => intval($recent_conversations),
            'recent_leads'         => intval($recent_leads),
            'daily_conversations'  => $daily_conversations,
            'top_queries'          => $top_queries,
        ];
    }

    /**
     * Get client IP address
     */
    private function get_client_ip() {
        $ip = '';
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
        } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
            $ip = $_SERVER['REMOTE_ADDR'];
        }
        return sanitize_text_field(trim($ip));
    }
}
