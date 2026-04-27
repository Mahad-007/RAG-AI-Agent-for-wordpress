<?php if (!defined('ABSPATH'))
    exit; ?>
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
                    <option value="openrouter">OpenRouter (Multi-Provider)</option>
                </select>
                <p class="description" id="provider-desc"></p>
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

            <!-- API Key fields — JS will show only the relevant one -->
            <div class="wp-rag-form-row wp-rag-key-row" id="openai-key-row">
                <label for="wp_rag_api_key_openai">OpenAI API Key</label>
                <div class="wp-rag-key-input-group">
                    <input type="password" id="wp_rag_api_key_openai" name="wp_rag_api_key_openai" placeholder="sk-..."
                        autocomplete="off">
                    <button type="button" class="button wp-rag-test-key-btn" data-provider="openai">🔑 Test Key</button>
                </div>
            </div>

            <div class="wp-rag-form-row wp-rag-key-row" id="anthropic-key-row">
                <label for="wp_rag_api_key_anthropic">Anthropic API Key</label>
                <div class="wp-rag-key-input-group">
                    <input type="password" id="wp_rag_api_key_anthropic" name="wp_rag_api_key_anthropic"
                        placeholder="sk-ant-..." autocomplete="off">
                    <button type="button" class="button wp-rag-test-key-btn" data-provider="anthropic">🔑 Test
                        Key</button>
                </div>
                <p class="description">Note: Anthropic doesn't provide embeddings. An OpenAI, Google, or OpenRouter key
                    is also needed for document processing.</p>
            </div>

            <div class="wp-rag-form-row wp-rag-key-row" id="google-key-row">
                <label for="wp_rag_api_key_google">Google API Key</label>
                <div class="wp-rag-key-input-group">
                    <input type="password" id="wp_rag_api_key_google" name="wp_rag_api_key_google" placeholder="AI..."
                        autocomplete="off">
                    <button type="button" class="button wp-rag-test-key-btn" data-provider="google">🔑 Test Key</button>
                </div>
            </div>

            <div class="wp-rag-form-row wp-rag-key-row" id="openrouter-key-row">
                <label for="wp_rag_api_key_openrouter">OpenRouter API Key</label>
                <div class="wp-rag-key-input-group">
                    <input type="password" id="wp_rag_api_key_openrouter" name="wp_rag_api_key_openrouter"
                        placeholder="sk-or-..." autocomplete="off">
                    <button type="button" class="button wp-rag-test-key-btn" data-provider="openrouter">🔑 Test
                        Key</button>
                </div>
                <p class="description">Get your key from <a href="https://openrouter.ai/keys" target="_blank"
                        rel="noopener noreferrer">openrouter.ai/keys</a>. One key gives you access to 100+ models.</p>
            </div>

            <div class="wp-rag-test-result" id="test-result" style="display:none;"></div>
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
                <p class="description">The phone number the bot will share when it can't answer a question from
                    documents.</p>
            </div>

            <div class="wp-rag-form-row">
                <label for="wp_rag_lead_trigger">Ask for Contact After (messages)</label>
                <input type="number" id="wp_rag_lead_trigger" name="wp_rag_lead_trigger" min="1" max="20" value="3">
                <p class="description">Number of user messages before the bot asks for contact information.</p>
            </div>
        </div>

        <!-- Site Content Sync -->
        <div class="wp-rag-card">
            <h2 class="wp-rag-card-title">
                <span class="dashicons dashicons-admin-site"></span>
                Site Content Sync
            </h2>

            <div class="wp-rag-form-row">
                <label>
                    <input type="checkbox" id="wp_rag_auto_sync" name="wp_rag_auto_sync" value="1">
                    Auto-sync when posts are published or updated
                </label>
                <p class="description">Automatically update the chatbot's knowledge when you publish or edit content.</p>
            </div>

            <div class="wp-rag-form-row">
                <label for="wp_rag_sync_post_types">Post Types to Sync</label>
                <input type="text" id="wp_rag_sync_post_types" name="wp_rag_sync_post_types" placeholder="post,page">
                <p class="description">Comma-separated list of post types to include. Common values: post, page, product</p>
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
                <textarea id="wp_rag_widget_welcome" name="wp_rag_widget_welcome" rows="3"
                    placeholder="Hi there! 👋 How can I help you today?"></textarea>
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