<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap wp-rag-admin">
    <h1 class="wp-rag-page-title">
        <span class="dashicons dashicons-admin-comments"></span>
        Conversations
    </h1>

    <div class="wp-rag-conversations-layout">
        <div class="wp-rag-card wp-rag-conversations-list-panel">
            <h2 class="wp-rag-card-title">All Conversations</h2>
            <div id="conversations-list" class="wp-rag-conversations-list">
                <p class="wp-rag-empty">Loading conversations...</p>
            </div>
            <div class="wp-rag-pagination" id="conversations-pagination"></div>
        </div>

        <div class="wp-rag-card wp-rag-conversation-detail-panel">
            <h2 class="wp-rag-card-title" id="conversation-detail-title">Select a conversation</h2>
            <div id="conversation-messages" class="wp-rag-conversation-messages">
                <p class="wp-rag-empty">Click a conversation to view messages</p>
            </div>
        </div>
    </div>
</div>
