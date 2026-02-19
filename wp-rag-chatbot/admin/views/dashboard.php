<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap wp-rag-admin">
    <h1 class="wp-rag-page-title">
        <span class="dashicons dashicons-format-chat"></span>
        RAG Chatbot Dashboard
    </h1>

    <div class="wp-rag-stats-grid" id="rag-stats-grid">
        <div class="wp-rag-stat-card wp-rag-stat-conversations">
            <div class="wp-rag-stat-icon">
                <span class="dashicons dashicons-admin-comments"></span>
            </div>
            <div class="wp-rag-stat-info">
                <span class="wp-rag-stat-number" id="stat-total-conversations">—</span>
                <span class="wp-rag-stat-label">Total Conversations</span>
            </div>
            <div class="wp-rag-stat-badge" id="stat-recent-conversations">— this week</div>
        </div>

        <div class="wp-rag-stat-card wp-rag-stat-leads">
            <div class="wp-rag-stat-icon">
                <span class="dashicons dashicons-groups"></span>
            </div>
            <div class="wp-rag-stat-info">
                <span class="wp-rag-stat-number" id="stat-total-leads">—</span>
                <span class="wp-rag-stat-label">Total Leads</span>
            </div>
            <div class="wp-rag-stat-badge" id="stat-recent-leads">— this week</div>
        </div>

        <div class="wp-rag-stat-card wp-rag-stat-messages">
            <div class="wp-rag-stat-icon">
                <span class="dashicons dashicons-email-alt"></span>
            </div>
            <div class="wp-rag-stat-info">
                <span class="wp-rag-stat-number" id="stat-total-messages">—</span>
                <span class="wp-rag-stat-label">Total Messages</span>
            </div>
        </div>

        <div class="wp-rag-stat-card wp-rag-stat-documents">
            <div class="wp-rag-stat-icon">
                <span class="dashicons dashicons-media-document"></span>
            </div>
            <div class="wp-rag-stat-info">
                <span class="wp-rag-stat-number" id="stat-total-documents">—</span>
                <span class="wp-rag-stat-label">Active Documents</span>
            </div>
        </div>
    </div>

    <div class="wp-rag-dashboard-grid">
        <div class="wp-rag-card">
            <h2 class="wp-rag-card-title">
                <span class="dashicons dashicons-chart-bar"></span>
                Conversations (Last 7 Days)
            </h2>
            <div class="wp-rag-chart-container">
                <canvas id="conversations-chart" width="600" height="250"></canvas>
            </div>
        </div>

        <div class="wp-rag-card">
            <h2 class="wp-rag-card-title">
                <span class="dashicons dashicons-search"></span>
                Top Queries
            </h2>
            <div id="top-queries-list" class="wp-rag-list">
                <p class="wp-rag-empty">Loading...</p>
            </div>
        </div>
    </div>

    <div class="wp-rag-card">
        <h2 class="wp-rag-card-title">
            <span class="dashicons dashicons-groups"></span>
            Recent Leads
        </h2>
        <div id="recent-leads-list">
            <p class="wp-rag-empty">Loading...</p>
        </div>
    </div>
</div>
