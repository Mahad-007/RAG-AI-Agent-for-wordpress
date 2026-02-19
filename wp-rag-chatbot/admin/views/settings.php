<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap wp-rag-admin">
    <h1 class="wp-rag-page-title">
        <span class="dashicons dashicons-admin-generic"></span>
        Settings
    </h1>

    <form id="rag-settings-form" class="wp-rag-settings-form">
        <!-- AI Provider Settings -->
        <div class="wp-rag-card">
            <h2 class="wp-rag-card-title">
                <span class="dashicons dashicons-cloud"></span>
                AI Provider Configuration
            </h2>

            <div class="wp-rag-form-row">
                <label for="wp_rag_provider">AI Provider</label>
                <select id="wp_rag_provider" name="wp_rag_provider">
                    <option value="openai">OpenAI</option>
                    <option value="anthropic">Anthropic</option>
                    <option value="google">Google Gemini</option>
                </select>
            </div>

            <div class="wp-rag-form-row">
                <label for="wp_rag_model">Chat Model</label>
                <select id="wp_rag_model" name="wp_rag_model">
                    <option value="">Select a model...</option>
                </select>
            </div>

            <div class="wp-rag-form-row" id="embedding-model-row">
                <label for="wp_rag_embedding_model">Embedding Model</label>
                <select id="wp_rag_embedding_model" name="wp_rag_embedding_model">
                    <option value="">Select embedding model...</option>
                </select>
                <p class="description" id="embedding-note"></p>
            </div>

            <div class="wp-rag-form-row" id="openai-key-row">
                <label for="wp_rag_api_key_openai">OpenAI API Key</label>
                <input type="password" id="wp_rag_api_key_openai" name="wp_rag_api_key_openai" placeholder="sk-..." autocomplete="off">
            </div>

            <div class="wp-rag-form-row" id="anthropic-key-row">
                <label for="wp_rag_api_key_anthropic">Anthropic API Key</label>
                <input type="password" id="wp_rag_api_key_anthropic" name="wp_rag_api_key_anthropic" placeholder="sk-ant-..." autocomplete="off">
                <p class="description">Note: Anthropic doesn't provide embeddings. An OpenAI or Google key is also needed for document processing.</p>
            </div>

            <div class="wp-rag-form-row" id="google-key-row">
                <label for="wp_rag_api_key_google">Google API Key</label>
                <input type="password" id="wp_rag_api_key_google" name="wp_rag_api_key_google" placeholder="AI..." autocomplete="off">
            </div>
        </div>

        <!-- Business Settings -->
        <div class="wp-rag-card">
            <h2 class="wp-rag-card-title">
                <span class="dashicons dashicons-building"></span>
                Business Settings
            </h2>

            <div class="wp-rag-form-row">
                <label for="wp_rag_company_phone">Company Phone Number</label>
                <input type="text" id="wp_rag_company_phone" name="wp_rag_company_phone" placeholder="(555) 123-4567">
                <p class="description">The phone number the bot will share when it can't answer a question from documents.</p>
            </div>

            <div class="wp-rag-form-row">
                <label for="wp_rag_lead_trigger">Ask for Contact After (messages)</label>
                <input type="number" id="wp_rag_lead_trigger" name="wp_rag_lead_trigger" min="1" max="20" value="3">
                <p class="description">Number of user messages before the bot asks for contact information.</p>
            </div>
        </div>

        <!-- Widget Customization -->
        <div class="wp-rag-card">
            <h2 class="wp-rag-card-title">
                <span class="dashicons dashicons-art"></span>
                Chat Widget Appearance
            </h2>

            <div class="wp-rag-form-row">
                <label for="wp_rag_bot_name">Bot Name</label>
                <input type="text" id="wp_rag_bot_name" name="wp_rag_bot_name" placeholder="AI Assistant">
            </div>

            <div class="wp-rag-form-row">
                <label for="wp_rag_widget_welcome">Welcome Message</label>
                <textarea id="wp_rag_widget_welcome" name="wp_rag_widget_welcome" rows="3" placeholder="Hi there! 👋 How can I help you today?"></textarea>
            </div>

            <div class="wp-rag-form-row">
                <label for="wp_rag_widget_color">Widget Color</label>
                <div class="wp-rag-color-picker">
                    <input type="color" id="wp_rag_widget_color" name="wp_rag_widget_color" value="#6C63FF">
                    <span class="wp-rag-color-value" id="color-value">#6C63FF</span>
                </div>
            </div>

            <div class="wp-rag-form-row">
                <label for="wp_rag_widget_position">Widget Position</label>
                <select id="wp_rag_widget_position" name="wp_rag_widget_position">
                    <option value="bottom-right">Bottom Right</option>
                    <option value="bottom-left">Bottom Left</option>
                </select>
            </div>

            <div class="wp-rag-widget-preview">
                <h3>Preview</h3>
                <div class="wp-rag-preview-container" id="widget-preview">
                    <div class="wp-rag-preview-fab" id="preview-fab">
                        <span class="dashicons dashicons-format-chat"></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="wp-rag-form-actions">
            <button type="submit" class="button button-primary button-hero" id="save-settings-btn">
                <span class="dashicons dashicons-saved"></span>
                Save Settings
            </button>
            <span class="wp-rag-save-status" id="save-status"></span>
        </div>
    </form>
</div>
