<?php
/**
 * RAG Engine — retrieval-augmented generation
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_RAG_Engine {

    private $embedding_engine;
    private $conversation_manager;

    public function __construct() {
        $this->embedding_engine = new WP_RAG_Embedding_Engine();
        $this->conversation_manager = new WP_RAG_Conversation_Manager();
    }

    /**
     * Process a user message and generate a RAG response
     * @param string $session_id Browser session ID
     * @param string $user_message The user's question
     * @return array ['response' => string, 'sources' => array, 'lead_prompt' => bool, 'error' => string]
     */
    public function chat($session_id, $user_message) {
        // Get or create conversation
        $conversation = $this->conversation_manager->get_or_create($session_id);
        if (isset($conversation['error'])) {
            return $conversation;
        }

        // Save user message
        $this->conversation_manager->add_message($conversation['id'], 'user', $user_message);

        // Generate query embedding
        $query_embedding = $this->embedding_engine->embed_query($user_message);
        if ($query_embedding === false) {
            return ['error' => 'Failed to generate query embedding. Please check your API key settings.'];
        }

        // Find similar chunks
        $similar_chunks = $this->embedding_engine->find_similar($query_embedding, 5);

        // Build the prompt
        $messages = $this->build_prompt($similar_chunks, $conversation['id'], $user_message);

        // Call LLM
        $provider = WP_RAG_Chatbot::get_provider();
        $result = $provider->chat($messages);

        if (isset($result['error'])) {
            return ['error' => 'AI service error: ' . $result['error']];
        }

        $response = $result['content'];
        $sources = [];

        // Check for NO_INFO tag
        if (strpos($response, '[NO_RELEVANT_CONTENT_FOUND]') !== false) {
            // Remove the tag from response
            $response = str_replace('[NO_RELEVANT_CONTENT_FOUND]', '', $response);
            $response = trim($response);
            // Don't include sources since we didn't use them
            $sources = [];
        } else {
            // Extract source info normally
            foreach ($similar_chunks as $chunk) {
                $source = $chunk['document_title'];
                if (!in_array($source, $sources)) {
                    $sources[] = $source;
                }
            }
        }

        // Save assistant message
        $this->conversation_manager->add_message(
            $conversation['id'],
            'assistant',
            $response,
            wp_json_encode($sources)
        );

        // Check if we should ask for lead info
        $should_ask_lead = $this->conversation_manager->should_ask_lead($conversation['id']);

        return [
            'response'    => $response,
            'sources'     => $sources,
            'lead_prompt' => $should_ask_lead,
        ];
    }

    /**
     * Build the prompt with system instructions, context, and history
     */
    private function build_prompt($similar_chunks, $conversation_id, $current_query) {
        $company_phone = get_option('wp_rag_company_phone', '');
        $bot_name = get_option('wp_rag_bot_name', 'AI Assistant');

        // Build context from retrieved chunks
        $context = '';
        if (!empty($similar_chunks)) {
            $context = "## Relevant Information from Documents\n\n";
            foreach ($similar_chunks as $i => $chunk) {
                $source = $chunk['document_title'];
                $heading = !empty($chunk['heading']) ? " > {$chunk['heading']}" : '';
                $context .= "### Source: {$source}{$heading}\n";
                $context .= $chunk['content'] . "\n\n";
            }
        }

        // Construct phone instruction ONLY if number exists
        $contact_instruction = "";
        if (!empty($company_phone)) {
            $contact_instruction = " For further assistance, please contact us at {$company_phone}.";
        }

        // System prompt
        $system_prompt = "You are {$bot_name}, a helpful and professional AI assistant. You MUST follow these rules strictly:

1. ONLY answer questions using the information provided in the 'Relevant Information from Documents' section below.
2. If the answer is not found in the provided document context, politely tell the user: \"I don't have that information in my documents.{$contact_instruction}\" AND append the tag `[NO_RELEVANT_CONTENT_FOUND]` at the very end of your response.
3. NEVER make up information or use your general knowledge. Every answer must come from the provided documents.
4. Integrate information naturally. Do NOT mention the document name in the text (e.g., avoid \"According to [document]...\").
5. Maintain the same formatting and structure as the source documents when presenting information.
6. Be conversational, friendly, and professional.
7. Keep responses concise but complete — aim for clarity.
8. DO NOT use greetings (like 'Hello', 'Hi there', 'Greetings') at the beginning of your responses. The conversation has already started. Jump directly into your answer.

{$context}";

        $messages = [
            ['role' => 'system', 'content' => $system_prompt],
        ];

        // Add conversation history (last 10 messages)
        $history = $this->conversation_manager->get_recent_messages($conversation_id, 10);
        foreach ($history as $msg) {
            // Skip if it's the current message we just stored
            if ($msg['role'] === 'user' && $msg['content'] === $current_query) {
                continue;
            }
            $messages[] = [
                'role'    => $msg['role'],
                'content' => $msg['content'],
            ];
        }

        // Add current query
        $messages[] = [
            'role'    => 'user',
            'content' => $current_query,
        ];

        return $messages;
    }
}
