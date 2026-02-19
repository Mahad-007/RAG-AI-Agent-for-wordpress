<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap wp-rag-admin">
    <h1 class="wp-rag-page-title">
        <span class="dashicons dashicons-groups"></span>
        Leads
        <span class="wp-rag-live-badge" id="leads-live-badge">● LIVE</span>
    </h1>

    <div class="wp-rag-card">
        <div class="wp-rag-table-header">
            <div class="wp-rag-table-info">
                <span id="leads-count">0 leads</span>
            </div>
            <div class="wp-rag-table-actions">
                <button class="button" id="leads-export-btn">
                    <span class="dashicons dashicons-download"></span> Export CSV
                </button>
            </div>
        </div>

        <table class="wp-rag-table" id="leads-table">
            <thead>
                <tr>
                    <th>Phone</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="leads-table-body">
                <tr>
                    <td colspan="5" class="wp-rag-empty">Loading leads...</td>
                </tr>
            </tbody>
        </table>

        <div class="wp-rag-pagination" id="leads-pagination"></div>
    </div>
</div>
