# WP RAG Chatbot

> Turn your WordPress site and documents into a 24/7 AI chatbot — no coding required.

Upload your documents **or sync your WordPress content** (posts, pages, products) and let your website answer visitor questions automatically. Captures leads while you sleep.

![WordPress](https://img.shields.io/badge/WordPress-6.0%2B-blue?logo=wordpress)
![PHP](https://img.shields.io/badge/PHP-8.0%2B-purple?logo=php)
![License](https://img.shields.io/badge/License-GPL%20v2-green)

---

## What It Does

WP RAG Chatbot uses **Retrieval-Augmented Generation (RAG)** to answer questions from your uploaded documents **and your WordPress site content** — not from general AI knowledge. This means:

- Answers are grounded in *your* content, not hallucinated
- The chatbot knows about your posts, pages, products, and uploaded docs
- Visitors get instant, accurate responses 24/7
- You capture contact information from interested visitors automatically

---

## Features

### Core
- **Document-Powered Q&A** — Upload DOCX files; the bot answers only from their content
- **WordPress Site Awareness** — Sync your posts, pages, WooCommerce products, and custom post types so the chatbot knows your entire site
- **Auto-Sync** — Optionally keep the chatbot up-to-date automatically when you publish or edit content
- **RAG Pipeline** — Automatic chunking, semantic embeddings, cosine similarity search
- **Lead Capture** — Collects phone, name, and email after a configurable number of messages
- **Multi-Turn Conversations** — Maintains context across the full chat session
- **Floating Chat Widget** — Customizable, responsive widget that works on any WordPress theme

### AI Provider Support
| Provider | Chat Models | Embeddings |
|----------|------------|-----------|
| OpenAI | GPT-4o, GPT-4o Mini, GPT-4 Turbo, GPT-3.5 Turbo | text-embedding-3-small/large, ada-002 |
| Anthropic | Claude Sonnet 4, Claude 3.5 Sonnet/Haiku | Via fallback provider |
| Google Gemini | Gemini 2.0 Flash, Gemini 1.5 Pro/Flash | text-embedding-004 |
| OpenRouter | 10+ models (Gemini, DeepSeek, Claude, GPT-4o, Llama, Mistral) | OpenAI embeddings via proxy |

### Admin Dashboard
- **Analytics** — Conversations, messages, leads, top queries (7-day rolling)
- **Leads Manager** — View and export captured contacts as CSV
- **Document Manager** — Upload DOCX files, sync site content, track processing status with source badges
- **Conversation Viewer** — Browse all chat sessions and message history
- **Settings** — Configure AI provider, API keys, widget appearance, lead trigger threshold, auto-sync preferences

### Widget Customization
- Bot name and welcome message
- Brand color (hex color picker)
- Widget position (bottom-right or bottom-left)
- Live preview in admin

---

## Screenshots

> *(Add screenshots here: admin dashboard, settings page, chat widget, lead capture form)*

---

## Installation

### Requirements
- WordPress 6.0+
- PHP 8.0+
- An API key from at least one supported AI provider (OpenAI, Anthropic, Google, or OpenRouter)

### Steps

1. Download the latest release ZIP from the [Releases](../../releases) page
2. In your WordPress admin, go to **Plugins → Add New → Upload Plugin**
3. Upload the ZIP file and click **Install Now**
4. Click **Activate Plugin**
5. Go to **WP RAG Chatbot -> Settings** and enter your API key
6. Go to **Documents** and upload a DOCX file or click **Sync Site Content** to ingest your WordPress posts and pages
7. Visit your site — the chat widget will appear in the bottom-right corner

### Manual Installation (via Git)

```bash
cd /path/to/wordpress/wp-content/plugins
git clone https://github.com/Mahad-007/RAG-AI-Agent-for-wordpress.git
```

Then activate the plugin from the WordPress admin.

---

## Configuration

### API Keys

Go to **WP RAG Chatbot → Settings → AI Configuration**:

1. Select your preferred AI provider
2. Enter your API key (stored securely in your WordPress database)
3. Click **Test Key** to verify the connection
4. Select your preferred chat model and embedding model
5. Save settings

**Recommended for beginners**: Use [OpenRouter](https://openrouter.ai) — one API key gives access to 10+ models from multiple providers.

### Widget Settings

| Setting | Description | Default |
|---------|-------------|---------|
| Bot Name | Display name shown in the chat header | AI Assistant |
| Welcome Message | First message shown to visitors | — |
| Widget Color | Primary brand color (hex) | #6C63FF |
| Widget Position | Bottom-right or bottom-left | Bottom-right |

### Business Settings

| Setting | Description | Default |
|---------|-------------|---------|
| Company Phone | Shown when bot can't answer from documents | — |
| Lead Trigger | Number of user messages before asking for contact info | 3 |

### Site Content Sync Settings

| Setting | Description | Default |
|---------|-------------|---------|
| Auto-Sync | Automatically update chatbot when posts are published/edited | Off |
| Post Types to Sync | Comma-separated list of post types to include | post,page |

---

## How It Works

```
Visitor sends message
        │
        ▼
Generate embedding for query
        │
        ▼
Cosine similarity search across all document chunks
        │
        ▼
Top 5 most relevant chunks retrieved
        │
        ▼
LLM generates answer from those chunks only
        │
        ▼
Response + source documents returned to visitor
        │
        ▼
(After N messages) Lead capture form shown
```

**Key behavior**: If no relevant content is found in your documents, the bot says so and optionally provides your company phone number. It does not make up answers.

---

## Document Processing

### DOCX Upload
1. **Upload** — DOCX file uploaded via admin (max 50MB)
2. **Parse** — Text extracted from Word XML (headings, paragraphs, tables, lists preserved)
3. **Chunk** — Text split into ~400-token chunks with 50-token overlap
4. **Embed** — Each chunk converted to a vector embedding via your selected provider
5. **Store** — Embeddings stored in your WordPress database as binary-packed floats

Processing happens automatically on upload. Status tracked as: `pending -> chunked -> processed`.

### Site Content Sync
1. **Extract** — Published posts, pages, products, and custom post types are pulled via WordPress APIs
2. **Clean** — HTML tags and shortcodes are stripped; content is converted to clean text
3. **Enrich** — Categories, tags, excerpts, and product metadata (price, SKU) are included
4. **Chunk & Embed** — Same pipeline as DOCX documents (chunking + vector embeddings)

Site content can be synced manually via the "Sync Site Content" button, or automatically via the auto-sync setting (hooks into `save_post` / `before_delete_post`).

Content sources are tracked with badges: **Upload**, **Post**, **Page**, **Product**, **CPT**, **Site Info**.

---

## REST API

The plugin exposes a REST API at `/wp-json/rag-chatbot/v1/`.

### Public Endpoints
| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/chat` | Send a message and get a response |
| POST | `/lead` | Submit lead contact information |

**Chat request:**
```json
POST /wp-json/rag-chatbot/v1/chat
{
  "session_id": "550e8400-e29b-41d4-a716-446655440000",
  "message": "What is your return policy?"
}
```

**Chat response:**
```json
{
  "response": "Our return policy allows returns within 30 days...",
  "sources": ["Return Policy Document"],
  "lead_prompt": false
}
```

### Admin Endpoints (require `manage_options`)
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/documents` | List all documents |
| POST | `/documents` | Upload a new document |
| DELETE | `/documents/{id}` | Delete a document |
| POST | `/site-content/sync` | Sync all WordPress site content |
| GET | `/site-content/status` | Get sync status and counts |
| DELETE | `/site-content` | Remove all site-synced content |
| GET | `/leads` | List captured leads |
| GET | `/conversations` | List conversations |
| GET | `/analytics` | Dashboard metrics |
| GET/POST | `/settings` | Get or save settings |

---

## Database

The plugin creates 5 tables on activation (prefixed with your WP table prefix):

| Table | Purpose |
|-------|---------|
| `rag_documents` | Document metadata, processing status, source type (`upload`/`site_post`/`site_page`/etc.) |
| `rag_chunks` | Text chunks with binary-packed embeddings |
| `rag_conversations` | Chat sessions (UUID-based) |
| `rag_messages` | Individual messages per session |
| `rag_leads` | Captured visitor contact info |

All tables are removed on plugin uninstall. The `rag_documents` table includes `source` and `source_id` columns to differentiate uploaded documents from synced site content.

---

## Security

- API keys are stored in `wp_options` (WordPress standard option storage)
- All admin endpoints require `manage_options` capability (Administrator role)
- Public `/chat` endpoint accepts only `session_id` (UUID) and `message` (string)
- Phone numbers validated server-side against NANP format
- Lead data stored in your own database — never sent to third parties
- DOCX files validated by extension and MIME type before upload

---

## Frequently Asked Questions

**Q: Does the bot use general ChatGPT knowledge?**
No. The bot answers only from your uploaded documents and synced site content. If the answer isn't in your content, it says so.

**Q: Do I pay per message?**
No. You pay your AI provider directly based on their pricing. The plugin itself has no per-message fee.

**Q: Does the chatbot know about my WordPress posts and pages?**
Yes. Click "Sync Site Content" on the Documents page to ingest your published posts, pages, and products. You can also enable auto-sync in Settings to keep it updated automatically.

**Q: Can I use this with Claude or Gemini instead of OpenAI?**
Yes. All four providers (OpenAI, Anthropic, Google Gemini, OpenRouter) are supported and switchable from the settings page.

**Q: Is visitor data shared with anyone?**
Only the message content is sent to your chosen AI provider to generate a response. Lead contact info stays in your database.

**Q: What happens if I deactivate the plugin?**
Your data (documents, conversations, leads) is preserved. Tables are only removed on full uninstall.

**Q: Can I use this on multiple sites?**
Yes, each site has its own independent installation with its own documents and settings.

---

## Roadmap

- [x] WordPress site content awareness (posts, pages, products, CPTs)
- [x] Auto-sync on publish/edit/delete
- [ ] PDF document support
- [ ] Plain TXT and Markdown support
- [ ] URL / webpage ingestion
- [ ] Async background processing for large documents
- [ ] Webhook integration (Zapier, Make, n8n)
- [ ] CRM push (HubSpot, Mailchimp, ActiveCampaign)
- [ ] Source citations displayed in chat widget
- [ ] Configurable retrieval count (top 3/5/10 chunks)
- [ ] Multi-language auto-detection
- [ ] Inline embed via shortcode `[wp_rag_chatbot]`
- [ ] WP-CLI commands for bulk import
- [ ] API key encryption at rest

---

## Contributing

Pull requests are welcome. For major changes, open an issue first to discuss what you'd like to change.

1. Fork the repository
2. Create your feature branch: `git checkout -b feature/pdf-support`
3. Commit your changes: `git commit -m 'feat: add PDF document support'`
4. Push to the branch: `git push origin feature/pdf-support`
5. Open a Pull Request

### Local Development Setup

```bash
git clone https://github.com/Mahad-007/RAG-AI-Agent-for-wordpress.git
cd wp-rag-chatbot
composer install
```

Set up a local WordPress instance (e.g. with [LocalWP](https://localwp.com)) and symlink the plugin folder into `wp-content/plugins/`.

---

## License

GPL v2 or later — see [LICENSE](LICENSE) for details.

---

## Support

- Open an [issue](../../issues) for bugs or feature requests
- For setup help, open a discussion in the [Discussions](../../discussions) tab

---

*Built with PHP, WordPress REST API, and vanilla JavaScript. No external dependencies required beyond your chosen AI provider.*
