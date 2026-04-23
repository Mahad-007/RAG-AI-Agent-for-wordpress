<?php
/**
 * OpenRouter LLM Provider
 * Routes through OpenRouter's unified API to access models from any provider.
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_RAG_OpenRouter_Provider extends WP_RAG_LLM_Provider {

    private $api_base = 'https://openrouter.ai/api/v1';

    public function get_name() {
        return 'OpenRouter';
    }

    public function get_models() {
        return [
            'google/gemini-2.0-flash-001'         => 'Gemini 2.0 Flash (Fast & Free tier)',
            'google/gemini-2.0-flash-thinking-exp' => 'Gemini 2.0 Flash Thinking',
            'deepseek/deepseek-chat-v3-0324'       => 'DeepSeek V3 (0324)',
            'anthropic/claude-3.5-sonnet'          => 'Claude 3.5 Sonnet',
            'anthropic/claude-3-haiku'             => 'Claude 3 Haiku (Fast)',
            'openai/gpt-4o'                        => 'GPT-4o',
            'openai/gpt-4o-mini'                   => 'GPT-4o Mini',
            'meta-llama/llama-3.3-70b-instruct'    => 'Llama 3.3 70B',
            'mistralai/mistral-large-2411'         => 'Mistral Large',
            'qwen/qwen-2.5-72b-instruct'           => 'Qwen 2.5 72B',
        ];
    }

    public function get_embedding_models() {
        return [
            'openai/text-embedding-3-small' => 'OpenAI Embedding 3 Small',
            'openai/text-embedding-3-large' => 'OpenAI Embedding 3 Large',
        ];
    }

    public function supports_embeddings() {
        return true;
    }

    public function chat(array $messages, array $options = []) {
        $validation = $this->validate_api_key();
        if ($validation !== true) {
            return $validation;
        }

        $model = $options['model'] ?? get_option('wp_rag_model', 'google/gemini-2.0-flash-001');
        $temperature = $options['temperature'] ?? 0.3;
        $max_tokens = $options['max_tokens'] ?? 1500;

        $body = [
            'model'       => $model,
            'messages'    => $messages,
            'temperature' => $temperature,
            'max_tokens'  => $max_tokens,
        ];

        $response = $this->http_request(
            $this->api_base . '/chat/completions',
            [
                'Authorization' => 'Bearer ' . $this->api_key,
                'Content-Type'  => 'application/json',
                'HTTP-Referer'  => home_url(),
                'X-Title'       => get_bloginfo('name') . ' RAG Chatbot',
            ],
            $body
        );

        if (isset($response['error'])) {
            return $response;
        }

        $content = '';
        if (
            is_array($response)
            && isset($response['choices'])
            && is_array($response['choices'])
            && !empty($response['choices'])
            && isset($response['choices'][0]['message']['content'])
        ) {
            $content = $response['choices'][0]['message']['content'];
        }

        return [
            'content' => $content,
            'usage'   => $response['usage'] ?? [],
        ];
    }

    public function embed(array $texts, $model = '') {
        $validation = $this->validate_api_key();
        if ($validation !== true) {
            return $validation;
        }

        if (empty($model)) {
            $model = get_option('wp_rag_embedding_model', 'openai/text-embedding-3-small');
        }

        $body = [
            'model' => $model,
            'input' => $texts,
        ];

        // Request dimensions if using OpenAI embedding 3
        if (strpos($model, 'text-embedding-3') !== false) {
            $configured_dims = get_option('wp_rag_embedding_dimensions', '');
            if (!empty($configured_dims) && intval($configured_dims) > 0) {
                $body['dimensions'] = intval($configured_dims);
            } else {
                // Fallback to model-native default dimensions
                $model_defaults = [
                    'text-embedding-3-small' => 1536,
                    'text-embedding-3-large' => 3072,
                ];
                foreach ($model_defaults as $model_key => $default_dim) {
                    if (strpos($model, $model_key) !== false) {
                        $body['dimensions'] = $default_dim;
                        break;
                    }
                }
            }
        }

        $response = $this->http_request(
            $this->api_base . '/embeddings',
            [
                'Authorization' => 'Bearer ' . $this->api_key,
                'Content-Type'  => 'application/json',
                'HTTP-Referer'  => home_url(),
                'X-Title'       => get_bloginfo('name') . ' RAG Chatbot',
            ],
            $body
        );

        if (isset($response['error'])) {
            return $response;
        }

        $embeddings = [];
        if (isset($response['data'])) {
            foreach ($response['data'] as $item) {
                $embeddings[] = $item['embedding'];
            }
        }

        return ['embeddings' => $embeddings];
    }
}
