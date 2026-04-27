/**
 * WP RAG Chatbot — Admin Dashboard Script
 */
(function ($) {
  "use strict";

  const API = wpRagAdmin.restUrl;
  const NONCE = wpRagAdmin.nonce;

  // Utility: API Call
  function apiCall(endpoint, method = "GET", data = null, isFormData = false) {
    const opts = {
      url: API + endpoint,
      method: method,
      beforeSend: function (xhr) {
        xhr.setRequestHeader("X-WP-Nonce", NONCE);
      },
    };
    if (data) {
      if (isFormData) {
        opts.data = data;
        opts.processData = false;
        opts.contentType = false;
      } else {
        opts.data = JSON.stringify(data);
        opts.contentType = "application/json";
      }
    }
    return $.ajax(opts);
  }

  // Utility: Toast notification
  function showToast(message, type = "success") {
    const toast = $(
      `<div class="wp-rag-toast wp-rag-toast-${type}">${message}</div>`,
    );
    $("body").append(toast);
    setTimeout(() => toast.fadeOut(300, () => toast.remove()), 3000);
  }

  // Utility: Format date
  function formatDate(dateStr) {
    if (!dateStr) return "—";
    const d = new Date(dateStr);
    return d.toLocaleDateString("en-US", {
      month: "short",
      day: "numeric",
      year: "numeric",
      hour: "2-digit",
      minute: "2-digit",
    });
  }

  // ====================================
  // DASHBOARD PAGE
  // ====================================
  function initDashboard() {
    if ($("#rag-stats-grid").length === 0) return;
    loadAnalytics();
  }

  function loadAnalytics() {
    apiCall("analytics")
      .done(function (data) {
        $("#stat-total-conversations").text(data.total_conversations || 0);
        $("#stat-total-leads").text(data.total_leads || 0);
        $("#stat-total-messages").text(data.total_messages || 0);
        $("#stat-total-documents").text(data.total_documents || 0);
        $("#stat-recent-conversations").text(
          (data.recent_conversations || 0) + " this week",
        );
        $("#stat-recent-leads").text((data.recent_leads || 0) + " this week");

        // Render chart
        renderChart(data.daily_conversations || []);

        // Render top queries
        renderTopQueries(data.top_queries || []);

        // Load recent leads
        loadRecentLeads();
      })
      .fail(function () {
        showToast("Failed to load analytics", "error");
      });
  }

  function renderChart(dailyData) {
    const canvas = document.getElementById("conversations-chart");
    if (!canvas) return;
    const ctx = canvas.getContext("2d");

    // Simple bar chart without external library
    const days = [];
    const counts = [];
    const today = new Date();

    for (let i = 6; i >= 0; i--) {
      const d = new Date(today);
      d.setDate(d.getDate() - i);
      const key = d.toISOString().split("T")[0];
      days.push(d.toLocaleDateString("en-US", { weekday: "short" }));
      const found = dailyData.find((item) => item.date === key);
      counts.push(found ? parseInt(found.count) : 0);
    }

    const maxCount = Math.max(...counts, 1);
    const width = canvas.width;
    const height = canvas.height;
    const barWidth = (width - 80) / 7;
    const chartHeight = height - 60;

    ctx.clearRect(0, 0, width, height);

    // Grid lines
    ctx.strokeStyle = "#E5E7EB";
    ctx.lineWidth = 1;
    for (let i = 0; i <= 4; i++) {
      const y = 20 + (chartHeight / 4) * i;
      ctx.beginPath();
      ctx.moveTo(40, y);
      ctx.lineTo(width - 20, y);
      ctx.stroke();

      ctx.fillStyle = "#6B7280";
      ctx.font = "11px sans-serif";
      ctx.textAlign = "right";
      ctx.fillText(Math.round(maxCount - (maxCount / 4) * i), 35, y + 4);
    }

    // Bars
    counts.forEach((count, i) => {
      const barH = (count / maxCount) * chartHeight;
      const x = 50 + i * barWidth + barWidth * 0.15;
      const y = 20 + chartHeight - barH;
      const w = barWidth * 0.7;

      // Gradient bar
      const gradient = ctx.createLinearGradient(x, y, x, y + barH);
      gradient.addColorStop(0, "#6C63FF");
      gradient.addColorStop(1, "#8B83FF");
      ctx.fillStyle = gradient;

      // Rounded rectangle top
      const radius = 4;
      ctx.beginPath();
      ctx.moveTo(x + radius, y);
      ctx.lineTo(x + w - radius, y);
      ctx.quadraticCurveTo(x + w, y, x + w, y + radius);
      ctx.lineTo(x + w, y + barH);
      ctx.lineTo(x, y + barH);
      ctx.lineTo(x, y + radius);
      ctx.quadraticCurveTo(x, y, x + radius, y);
      ctx.fill();

      // Count label on top
      if (count > 0) {
        ctx.fillStyle = "#1F2937";
        ctx.font = "bold 12px sans-serif";
        ctx.textAlign = "center";
        ctx.fillText(count, x + w / 2, y - 6);
      }

      // Day label
      ctx.fillStyle = "#6B7280";
      ctx.font = "12px sans-serif";
      ctx.textAlign = "center";
      ctx.fillText(days[i], x + w / 2, height - 10);
    });
  }

  function renderTopQueries(queries) {
    const list = $("#top-queries-list");
    if (queries.length === 0) {
      list.html('<p class="wp-rag-empty">No queries yet</p>');
      return;
    }
    let html = "";
    queries.forEach((q) => {
      const text =
        q.content.length > 60 ? q.content.substring(0, 60) + "..." : q.content;
      html += `<div class="wp-rag-list-item">
                <span class="wp-rag-list-item-text" title="${q.content}">${text}</span>
                <span class="wp-rag-list-item-count">${q.count}×</span>
            </div>`;
    });
    list.html(html);
  }

  function loadRecentLeads() {
    apiCall("leads?per_page=5").done(function (data) {
      const container = $("#recent-leads-list");
      if (!data.items || data.items.length === 0) {
        container.html('<p class="wp-rag-empty">No leads captured yet</p>');
        return;
      }
      let html =
        '<table class="wp-rag-table"><thead><tr><th>Phone</th><th>Name</th><th>Email</th><th>Date</th></tr></thead><tbody>';
      data.items.forEach((lead) => {
        html += `<tr>
                    <td><strong>${lead.phone || "—"}</strong></td>
                    <td>${lead.name || "—"}</td>
                    <td>${lead.email || "—"}</td>
                    <td>${formatDate(lead.created_at)}</td>
                </tr>`;
      });
      html += "</tbody></table>";
      container.html(html);
    });
  }

  // ====================================
  // LEADS PAGE
  // ====================================
  let currentLeadsPage = 1;

  window.deleteLead = function (id) {
    if (!confirm("Are you sure you want to delete this lead?")) return;
    apiCall(`leads/${id}`, "DELETE")
      .done(function () {
        showToast("Lead deleted");
        loadLeads(currentLeadsPage);
      })
      .fail(function (xhr) {
        const msg = xhr.responseJSON ? xhr.responseJSON.error : "Failed to delete lead";
        showToast(msg, "error");
      });
  };

  function initLeads() {
    if ($("#leads-table").length === 0) return;
    loadLeads();
    // Auto-refresh every 10 seconds
    setInterval(loadLeads, 10000);

    $("#leads-export-btn").on("click", exportLeadsCsv);
  }

  function loadLeads(page = currentLeadsPage) {
    currentLeadsPage = page;
    apiCall(`leads?page=${page}&per_page=20`).done(function (data) {
      const tbody = $("#leads-table-body");
      $("#leads-count").text(
        `${data.total} lead${data.total !== 1 ? "s" : ""}`,
      );

      if (!data.items || data.items.length === 0) {
        tbody.html(
          '<tr><td colspan="5" class="wp-rag-empty">No leads yet. They\'ll appear here in real-time!</td></tr>',
        );
        return;
      }

      let html = "";
      data.items.forEach((lead) => {
        html += `<tr>
                    <td><strong>${lead.phone || "—"}</strong></td>
                    <td>${lead.name || "—"}</td>
                    <td>${lead.email || "—"}</td>
                    <td>${formatDate(lead.created_at)}</td>
                    <td>
                        ${
                          lead.conversation_id
                            ? `<button class="wp-rag-btn wp-rag-btn-primary" onclick="window.location.href='admin.php?page=wp-rag-conversations&id=${lead.conversation_id}'">View Chat</button>`
                            : ""
                        }
                        <button class="wp-rag-btn wp-rag-btn-danger" style="margin-left: 4px;" onclick="deleteLead(${lead.id})">Delete</button>
                    </td>
                </tr>`;
      });
      tbody.html(html);

      renderPagination("#leads-pagination", data, loadLeads);
    });
  }

  function exportLeadsCsv() {
    apiCall("leads?per_page=10000").done(function (data) {
      if (!data.items || data.items.length === 0) {
        showToast("No leads to export", "info");
        return;
      }
      let csv = "Phone,Name,Email,Date\n";
      data.items.forEach((l) => {
        csv += `"${l.phone || ""}","${l.name || ""}","${l.email || ""}","${l.created_at || ""}"\n`;
      });
      const blob = new Blob([csv], { type: "text/csv" });
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = "rag-chatbot-leads.csv";
      a.click();
      URL.revokeObjectURL(url);
      showToast("CSV exported!");
    });
  }

  // ====================================
  // DOCUMENTS PAGE
  // ====================================
  // Source type labels for display
  const sourceLabels = {
    upload: "Upload",
    site_post: "Post",
    site_page: "Page",
    site_product: "Product",
    site_cpt: "CPT",
    site_info: "Site Info",
  };

  function initDocuments() {
    if ($("#documents-table").length === 0) return;
    loadDocuments();
    loadSiteSyncStatus();

    // Site content sync buttons
    $("#sync-site-content-btn").on("click", syncSiteContent);
    $("#delete-site-content-btn").on("click", deleteSiteContent);

    const uploadArea = $("#upload-area");
    const fileInput = $("#document-upload");

    // Open file picker when upload area is clicked, but not when the
    // click originated from the hidden file input itself
    uploadArea.on("click", function (e) {
      if (e.target !== fileInput[0]) {
        fileInput.trigger("click");
      }
    });

    // Stop clicks on the file input from bubbling to the upload area
    fileInput.on("click", function (e) {
      e.stopPropagation();
    });

    fileInput.on("change", function () {
      if (this.files.length > 0) uploadDocument(this.files[0]);
    });

    // Drag and drop
    uploadArea
      .on("dragover", function (e) {
        e.preventDefault();
        $(this).addClass("dragover");
      })
      .on("dragleave drop", function (e) {
        e.preventDefault();
        $(this).removeClass("dragover");
        if (
          e.type === "drop" &&
          e.originalEvent.dataTransfer.files.length > 0
        ) {
          uploadDocument(e.originalEvent.dataTransfer.files[0]);
        }
      });
  }

  function uploadDocument(file) {
    if (!file.name.endsWith(".docx")) {
      showToast("Please upload a DOCX file", "error");
      return;
    }

    const formData = new FormData();
    formData.append("document", file);

    const progress = $("#upload-progress");
    const progressFill = $("#upload-progress-fill");
    const progressText = $("#upload-progress-text");

    progress.show();
    progressFill.css("width", "30%");
    progressText.text("Uploading and processing document...");

    $.ajax({
      url: API + "documents",
      method: "POST",
      data: formData,
      processData: false,
      contentType: false,
      beforeSend: function (xhr) {
        xhr.setRequestHeader("X-WP-Nonce", NONCE);
      },
      xhr: function () {
        const xhr = new XMLHttpRequest();
        xhr.upload.addEventListener("progress", function (e) {
          if (e.lengthComputable) {
            const pct = Math.min(30 + (e.loaded / e.total) * 40, 70);
            progressFill.css("width", pct + "%");
          }
        });
        return xhr;
      },
    })
      .done(function (data) {
        progressFill.css("width", "100%");
        progressText.text("Document processed successfully!");
        if (data.warning) {
          showToast(data.warning, "info");
        } else {
          showToast(
            `Document uploaded: ${data.chunks} chunks, ${data.embedded} embeddings`,
          );
        }
        setTimeout(() => {
          progress.hide();
          progressFill.css("width", "0%");
        }, 2000);
        loadDocuments();
        $("#document-upload").val("");
      })
      .fail(function (xhr) {
        const err = xhr.responseJSON ? xhr.responseJSON.error : "Upload failed";
        progressFill.css("width", "0%");
        progressText.text("Error: " + err);
        showToast("Upload failed: " + err, "error");
        setTimeout(() => progress.hide(), 3000);
      });
  }

  function loadDocuments() {
    apiCall("documents").done(function (data) {
      const tbody = $("#documents-table-body");
      const docs = data.documents || [];

      if (docs.length === 0) {
        tbody.html(
          '<tr><td colspan="7" class="wp-rag-empty">No documents yet</td></tr>',
        );
        return;
      }

      let html = "";
      docs.forEach((doc) => {
        const statusClass = "wp-rag-status-" + doc.status;
        const source = doc.source || "upload";
        const sourceLabel = sourceLabels[source] || source;
        const isUpload = source === "upload";
        const fileInfo = isUpload
          ? `${doc.filename} <small>(${doc.file_size ? (doc.file_size / 1024).toFixed(1) + " KB" : "—"})</small>`
          : "—";
        html += `<tr>
                    <td><strong>${doc.title}</strong></td>
                    <td>${fileInfo}</td>
                    <td>${doc.chunk_count || 0}</td>
                    <td><span class="wp-rag-status ${statusClass}">${doc.status}</span></td>
                    <td><span class="wp-rag-source wp-rag-source-${source}">${sourceLabel}</span></td>
                    <td>${formatDate(doc.created_at)}</td>
                    <td>
                        ${
                          doc.status === "chunked"
                            ? `<button class="wp-rag-btn wp-rag-btn-primary" onclick="processDocument(${doc.id})">Embed</button> `
                            : ""
                        }
                        <button class="wp-rag-btn wp-rag-btn-danger" onclick="deleteDocument(${doc.id})">Delete</button>
                    </td>
                </tr>`;
      });
      tbody.html(html);
    });
  }

  window.processDocument = function (id) {
    showToast("Processing embeddings...", "info");
    apiCall(`documents/${id}/process`, "POST")
      .done(function (data) {
        showToast(`Embedded ${data.embedded} chunks!`);
        loadDocuments();
      })
      .fail(function (xhr) {
        const err = xhr.responseJSON
          ? xhr.responseJSON.error
          : "Processing failed";
        showToast("Error: " + err, "error");
      });
  };

  window.deleteDocument = function (id) {
    if (!confirm("Delete this document and all its embeddings?")) return;
    apiCall(`documents/${id}`, "DELETE")
      .done(function () {
        showToast("Document deleted");
        loadDocuments();
      })
      .fail(function () {
        showToast("Failed to delete document", "error");
      });
  };

  // ====================================
  // SITE CONTENT SYNC
  // ====================================
  function loadSiteSyncStatus() {
    const container = $("#site-sync-status");
    if (container.length === 0) return;

    apiCall("site-content/status")
      .done(function (data) {
        if (data.total_documents === 0) {
          container.html(
            '<p style="color: #666;">No site content synced yet. Click "Sync Site Content" to get started.</p>',
          );
          return;
        }

        let html = '<div class="wp-rag-sync-stats">';
        html += `<span><strong>${data.total_documents}</strong> documents</span>`;
        html += `<span><strong>${data.total_chunks}</strong> chunks</span>`;

        if (data.by_source) {
          const parts = [];
          Object.entries(data.by_source).forEach(([src, info]) => {
            const label = sourceLabels[src] || src;
            parts.push(`${info.documents} ${label.toLowerCase()}${info.documents !== 1 ? "s" : ""}`);
          });
          if (parts.length > 0) {
            html += `<span>(${parts.join(", ")})</span>`;
          }
        }

        if (data.last_sync) {
          html += `<span>Last sync: ${formatDate(data.last_sync)}</span>`;
        }
        html += "</div>";
        container.html(html);
      })
      .fail(function () {
        container.html('<p style="color: #666;">Could not load sync status.</p>');
      });
  }

  function syncSiteContent() {
    const btn = $("#sync-site-content-btn");
    const progressText = $("#sync-progress-text");

    btn.prop("disabled", true);
    btn.html(
      '<span class="dashicons dashicons-update wp-rag-spin" style="font-size: 16px; width: 16px; height: 16px; margin-right: 4px;"></span> Syncing...',
    );
    progressText.show().text("Syncing site content, this may take a moment...");

    $.ajax({
      url: API + "site-content/sync",
      method: "POST",
      timeout: 300000,
      beforeSend: function (xhr) {
        xhr.setRequestHeader("X-WP-Nonce", NONCE);
      },
    })
      .done(function (data) {
        const errCount = data.errors ? data.errors.length : 0;
        if (errCount > 0) {
          showToast(
            `Synced ${data.synced} items with ${errCount} error(s)`,
            "info",
          );
        } else {
          showToast(`Successfully synced ${data.synced} items!`);
        }
        loadDocuments();
        loadSiteSyncStatus();
      })
      .fail(function (xhr) {
        const err = xhr.responseJSON
          ? xhr.responseJSON.error
          : "Sync failed";
        showToast("Sync failed: " + err, "error");
      })
      .always(function () {
        btn
          .prop("disabled", false)
          .html(
            '<span class="dashicons dashicons-update" style="font-size: 16px; width: 16px; height: 16px; margin-right: 4px;"></span> Sync Site Content',
          );
        progressText.hide();
      });
  }

  function deleteSiteContent() {
    if (
      !confirm(
        "Remove all site-synced content from the chatbot? Uploaded documents will not be affected.",
      )
    )
      return;

    apiCall("site-content", "DELETE")
      .done(function (data) {
        showToast(`Removed ${data.deleted} site content document(s)`);
        loadDocuments();
        loadSiteSyncStatus();
      })
      .fail(function () {
        showToast("Failed to remove site content", "error");
      });
  }

  // ====================================
  // CONVERSATIONS PAGE
  // ====================================
  let currentConvPage = 1;

  function initConversations() {
    if ($("#conversations-list").length === 0) return;
    loadConversations();

    // Check URL for specific conversation
    const params = new URLSearchParams(window.location.search);
    const convId = params.get("id");
    if (convId) {
      setTimeout(() => loadConversationMessages(convId), 500);
    }
  }

  function loadConversations(page = currentConvPage) {
    currentConvPage = page;
    apiCall(`conversations?page=${page}`).done(function (data) {
      const list = $("#conversations-list");

      if (!data.items || data.items.length === 0) {
        list.html('<p class="wp-rag-empty">No conversations yet</p>');
        return;
      }

      let html = "";
      data.items.forEach((conv) => {
        const hasLead = conv.phone || conv.name || conv.email;
        html += `<div class="wp-rag-conversation-item" data-id="${conv.id}" onclick="loadConversationMessages(${conv.id})">
                    <div class="wp-rag-conversation-item-header">
                        <span class="wp-rag-conversation-item-id">#${conv.id}</span>
                        <span class="wp-rag-conversation-item-date">${formatDate(conv.created_at)}</span>
                    </div>
                    <div class="wp-rag-conversation-item-preview">${conv.session_id.substring(0, 8)}...</div>
                    <div class="wp-rag-conversation-item-meta">
                        <span>💬 ${conv.message_count || 0} messages</span>
                        ${hasLead ? `<span>✅ Lead: ${conv.phone || conv.name || conv.email}</span>` : "<span>❌ No lead</span>"}
                    </div>
                </div>`;
      });
      list.html(html);

      renderPagination("#conversations-pagination", data, loadConversations);
    });
  }

  window.loadConversationMessages = function (id) {
    // Highlight active conversation
    $(".wp-rag-conversation-item").removeClass("active");
    $(`.wp-rag-conversation-item[data-id="${id}"]`).addClass("active");

    $("#conversation-detail-title").text("Conversation #" + id);

    apiCall(`conversations/${id}`).done(function (data) {
      const container = $("#conversation-messages");
      const messages = data.messages || [];

      if (messages.length === 0) {
        container.html(
          '<p class="wp-rag-empty">No messages in this conversation</p>',
        );
        return;
      }

      let html = "";
      messages.forEach((msg) => {
        const isUser = msg.role === "user";
        html += `<div class="wp-rag-message wp-rag-message-${msg.role}">
                    <div class="wp-rag-message-bubble">
                        ${msg.content}
                        <div class="wp-rag-message-time">${formatDate(msg.created_at)}</div>
                    </div>
                </div>`;
      });
      container.html(html);
      container.scrollTop(container[0].scrollHeight);
    });
  };

  // ====================================
  // SETTINGS PAGE
  // ====================================
  let providersData = {};

  // Provider-to-key-row mapping
  const providerKeyMap = {
    openai: 'openai-key-row',
    anthropic: 'anthropic-key-row',
    google: 'google-key-row',
    openrouter: 'openrouter-key-row',
  };

  // Provider descriptions
  const providerDescriptions = {
    openai: 'Direct access to OpenAI models (GPT-4o, GPT-3.5). Requires an OpenAI API key.',
    anthropic: 'Direct access to Anthropic Claude models. Requires an Anthropic API key. Note: needs another provider for embeddings.',
    google: 'Direct access to Google Gemini models. Requires a Google AI API key.',
    openrouter: 'Access 100+ models from all providers with a single API key. Great for flexibility and cost optimization.',
  };

  function initSettings() {
    if ($("#rag-settings-form").length === 0) return;

    // Show the default provider's key row immediately so users can
    // enter their API key even before (or if) the AJAX call completes
    showProviderKeyRow($("#wp_rag_provider").val());

    loadSettings();

    $("#rag-settings-form").on("submit", function (e) {
      e.preventDefault();
      saveSettings();
    });

    $("#wp_rag_provider").on("change", function () {
      const provider = $(this).val();
      updateModelOptions(provider);
      showProviderKeyRow(provider);
    });

    $("#wp_rag_widget_color").on("input change", function () {
      const color = $(this).val();
      $("#color-value").text(color);
      $("#preview-fab").css("background", color);
      $("#preview-fab").css("background-color", color);
    });

    // Test key buttons
    $(document).on('click', '.wp-rag-test-key-btn', function () {
      const provider = $(this).data('provider');
      testApiKey(provider);
    });
  }

  function showProviderKeyRow(provider) {
    // Hide all key rows first
    $('.wp-rag-key-row').hide();
    // Show only the relevant one
    const rowId = providerKeyMap[provider];
    if (rowId) {
      $('#' + rowId).show();
    }
    // Update provider description
    $('#provider-desc').text(providerDescriptions[provider] || '');
    // Hide any previous test results
    $('#test-result').hide();
  }

  function loadSettings() {
    apiCall("settings").done(function (data) {
      const s = data.settings;
      providersData = data.providers;

      $("#wp_rag_provider").val(s.provider);
      $("#wp_rag_company_phone").val(s.company_phone);
      $("#wp_rag_widget_color").val(s.widget_color);
      $("#color-value").text(s.widget_color);
      $("#preview-fab").css("background", s.widget_color);
      $("#wp_rag_widget_position").val(s.widget_position);
      $("#wp_rag_widget_welcome").val(s.widget_welcome);
      $("#wp_rag_bot_name").val(s.bot_name);
      $("#wp_rag_lead_trigger").val(s.lead_trigger);

      // Site content sync settings
      $("#wp_rag_auto_sync").prop("checked", s.auto_sync === "1");
      $("#wp_rag_sync_post_types").val(s.sync_post_types);

      // Show masked API keys as placeholders
      if (s.api_key_openai)
        $("#wp_rag_api_key_openai").attr("placeholder", s.api_key_openai + ' (saved)');
      if (s.api_key_anthropic)
        $("#wp_rag_api_key_anthropic").attr("placeholder", s.api_key_anthropic + ' (saved)');
      if (s.api_key_google)
        $("#wp_rag_api_key_google").attr("placeholder", s.api_key_google + ' (saved)');
      if (s.api_key_openrouter)
        $("#wp_rag_api_key_openrouter").attr("placeholder", s.api_key_openrouter + ' (saved)');

      // Show only the relevant key row
      showProviderKeyRow(s.provider);

      updateModelOptions(s.provider, s.model, s.embedding_model);
    }).fail(function () {
      showToast("Failed to load settings. Please refresh the page.", "error");
      // Still show the key row so users can enter their API key
      showProviderKeyRow($("#wp_rag_provider").val());
    });
  }

  function updateModelOptions(provider, selectedModel, selectedEmbedding) {
    const modelSelect = $("#wp_rag_model");
    const embeddingSelect = $("#wp_rag_embedding_model");
    const embeddingNote = $("#embedding-note");

    modelSelect.empty();
    embeddingSelect.empty();

    if (providersData[provider]) {
      const models = providersData[provider].models;
      Object.entries(models).forEach(([id, name]) => {
        modelSelect.append(
          `<option value="${id}" ${id === selectedModel ? "selected" : ""}>${name}</option>`,
        );
      });

      const embModels = providersData[provider].embedding_models;
      if (embModels && Object.keys(embModels).length > 0) {
        Object.entries(embModels).forEach(([id, name]) => {
          embeddingSelect.append(
            `<option value="${id}" ${id === selectedEmbedding ? "selected" : ""}>${name}</option>`,
          );
        });
        embeddingNote.text("");
      } else {
        embeddingSelect.append(
          '<option value="">Not available — will use another provider</option>',
        );
        embeddingNote.text(
          "This provider does not support embeddings. Configure an OpenAI, Google, or OpenRouter API key for document processing.",
        );
      }
    }
  }

  function testApiKey(provider) {
    const keyInput = $(`#wp_rag_api_key_${provider}`);
    const apiKey = keyInput.val().trim();
    const resultDiv = $('#test-result');

    resultDiv.show().removeClass('success error').addClass('testing').text('🔄 Testing API key...');

    apiCall('test-key', 'POST', {
      provider: provider,
      api_key: apiKey || '',
    }).done(function (data) {
      if (data.success) {
        resultDiv.removeClass('testing').addClass('success').text('✅ ' + data.message);
      } else {
        resultDiv.removeClass('testing').addClass('error').text('❌ ' + data.message);
      }
    }).fail(function (xhr) {
      const err = xhr.responseJSON ? xhr.responseJSON.message : 'Connection failed';
      resultDiv.removeClass('testing').addClass('error').text('❌ Test failed: ' + err);
    });
  }

  function saveSettings() {
    const data = {};
    const fields = [
      "wp_rag_provider",
      "wp_rag_model",
      "wp_rag_embedding_model",
      "wp_rag_company_phone",
      "wp_rag_widget_color",
      "wp_rag_widget_position",
      "wp_rag_widget_welcome",
      "wp_rag_bot_name",
      "wp_rag_lead_trigger",
      "wp_rag_sync_post_types",
    ];

    fields.forEach((field) => {
      const el = $(`#${field}`);
      if (el.length) data[field] = el.val();
    });

    // Checkbox: auto_sync
    data["wp_rag_auto_sync"] = $("#wp_rag_auto_sync").is(":checked") ? "1" : "0";

    // Only send API keys if user typed a new one (not the masked placeholder)
    ["openai", "anthropic", "google", "openrouter"].forEach((provider) => {
      const el = $(`#wp_rag_api_key_${provider}`);
      const val = el.val();
      if (val && val !== "" && !val.startsWith("••")) {
        data[`wp_rag_api_key_${provider}`] = val;
      }
    });

    const btn = $("#save-settings-btn");
    btn.prop("disabled", true).text("Saving...");

    apiCall("settings", "POST", data)
      .done(function () {
        showToast("Settings saved!");
        $("#save-status").text("✓ Saved").fadeIn().delay(2000).fadeOut();
      })
      .fail(function (xhr) {
        const err = xhr.responseJSON ? xhr.responseJSON.message : "Save failed";
        showToast("Failed to save settings: " + err, "error");
      })
      .always(function () {
        btn
          .prop("disabled", false)
          .html(
            '<span class="dashicons dashicons-saved"></span> Save Settings',
          );
      });
  }

  // ====================================
  // PAGINATION HELPER
  // ====================================
  function renderPagination(selector, data, callback) {
    const container = $(selector);
    container.empty();

    if (data.pages <= 1) return;

    for (let i = 1; i <= data.pages; i++) {
      const btn = $(
        `<button class="${i === data.page ? "active" : ""}">${i}</button>`,
      );
      btn.on("click", () => callback(i));
      container.append(btn);
    }
  }

  // ====================================
  // INIT
  // ====================================
  $(document).ready(function () {
    initDashboard();
    initLeads();
    initDocuments();
    initConversations();
    initSettings();
  });
})(jQuery);
