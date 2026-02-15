# WC Semantic Search

A production-grade WooCommerce plugin that replaces the default product search with AI-powered semantic search using embedding vectors. Customers find what they mean, not just what they type.

## Features

- **Semantic Search** — Understands intent behind search queries instead of relying on exact keyword matches.
- **Hybrid Scoring** — Combines semantic similarity (70%) with keyword relevance (30%) for best results.
- **Multiple Embedding Providers** — Choose between OpenAI, Google Gemini, or Cohere for generating embeddings.
- **Multiple Vector Storage Backends** — Store vectors in MySQL (built-in), Pinecone, or Supabase (pgvector).
- **Dual-Write Architecture** — MySQL always holds a canonical copy of all vectors. External drivers receive writes simultaneously.
- **Zero-Cost Storage Migration** — Switch between storage backends without re-embedding. Existing vectors are migrated directly from MySQL.
- **Background & Synchronous Indexing** — Reindex products in the background via Action Scheduler, or synchronously with a real-time progress bar.
- **Automatic Indexing** — Products are indexed automatically when created or updated.
- **Admin Settings Page** — Full configuration UI under WooCommerce menu with live progress feedback.
- **Clean Architecture** — SOLID principles, interfaces, dependency injection, PSR-4 autoloading.

## Requirements

- **WordPress** 6.0+
- **WooCommerce** (active)
- **PHP** 7.4+
- **Composer** (for dependency management)

## Installation

1. Clone or download the plugin into your WordPress plugins directory:

   ```bash
   cd wp-content/plugins/
   git clone https://github.com/muhammadZihad/woo-ai-search.git wc-semantic-search
   ```

2. Install Composer dependencies:

   ```bash
   cd wc-semantic-search
   composer install
   ```

3. Activate the plugin from **Plugins > Installed Plugins** in WordPress admin.

4. Navigate to **WooCommerce > Semantic Search** to configure your embedding provider and storage backend.

## Configuration

### Embedding Provider

Select one of the supported providers and enter your API key:

| Provider | Model | Dimensions |
|----------|-------|------------|
| OpenAI | `text-embedding-3-small` | 1536 |
| Google Gemini | `gemini-embedding-001` | 768 |
| Cohere | `embed-english-v3.0` | 1024 |

### Vector Storage

| Backend | Description | Requirements |
|---------|-------------|--------------|
| **MySQL** (default) | Stores vectors in a custom table. Cosine similarity computed in PHP. Best for catalogs up to ~5,000 products. | None — works out of the box. |
| **Pinecone** | Managed vector database. Fast at scale. | API key + Index URL. Index dimensions must match your provider. |
| **Supabase** | PostgreSQL with pgvector extension. | Project URL + API key. Requires `wcss_vectors` table with pgvector. |

> **Important:** When using Pinecone or Supabase, ensure your index/table is configured with the same vector dimensions as your chosen embedding provider.

## How It Works

### Indexing

1. When a product is saved (or during a bulk reindex), the plugin builds a structured text representation of the product (title, description, categories, tags, attributes, SKU, price).
2. The text is sent to your configured embedding provider to generate a vector.
3. The vector is stored via the active storage backend.

### Searching

1. A customer's search query is converted to an embedding vector.
2. The vector is compared against all stored product vectors using cosine similarity.
3. Results are scored using hybrid weighting: `0.7 × semantic_score + 0.3 × keyword_score`.
4. WooCommerce's product query is overridden with the ranked results.

### Storage Migration

When you switch storage backends (e.g., MySQL to Pinecone):

- **To MySQL:** No migration needed — MySQL always has all data.
- **To an external driver:** A "Migrate Now" button appears. Click it to copy all vectors from MySQL to the new backend in batches — no re-embedding, zero API cost.
- **Provider changed simultaneously:** Vectors are incompatible. A reindex notice is shown instead.

## File Structure

```
wc-semantic-search/
├── wc-semantic-search.php          # Plugin bootstrap
├── uninstall.php                   # Cleanup on uninstall
├── composer.json                   # Composer config (PSR-4 autoloading)
├── assets/
│   ├── css/admin.css               # Admin page styles
│   └── js/admin.js                 # Admin page scripts
└── includes/
    ├── Plugin.php                  # Main DI container & hook wiring
    ├── Activator.php               # Activation (DB table creation)
    ├── Deactivator.php             # Deactivation cleanup
    ├── Search_Override.php         # WooCommerce search query override
    ├── helpers.php                 # dd() and dump() helpers
    ├── Admin/
    │   └── Settings_Page.php       # Settings UI, AJAX handlers
    ├── Interfaces/
    │   ├── Embedding_Provider_Interface.php
    │   └── Vector_Storage_Interface.php
    ├── Providers/
    │   ├── OpenAI_Provider.php
    │   ├── Gemini_Provider.php
    │   └── Cohere_Provider.php
    ├── Services/
    │   ├── Embedding_Service.php   # Embedding generation + caching
    │   ├── Indexing_Service.php    # Product indexing hooks
    │   ├── Search_Service.php      # Hybrid search logic
    │   ├── Product_Text_Builder.php# Structured text builder
    │   └── Migration_Service.php   # Storage migration batches
    └── Storage/
        ├── MySQL_Storage.php       # MySQL vector storage
        ├── Pinecone_Storage.php    # Pinecone vector storage
        ├── Supabase_Storage.php    # Supabase vector storage
        └── Dual_Write_Storage.php  # Dual-write decorator
```

## Architecture

The plugin follows SOLID principles with a clean separation of concerns:

- **Interfaces** define contracts for embedding providers and storage backends.
- **Dependency Injection** — `Plugin.php` acts as a DI container, wiring implementations based on settings.
- **Decorator Pattern** — `Dual_Write_Storage` wraps MySQL + external storage transparently.
- **Strategy Pattern** — Providers and storage backends are interchangeable via their interfaces.
- **PSR-4 Autoloading** — All classes under the `WCSS\` namespace, loaded via Composer.

## Development

### Debug Helpers

The plugin includes `dd()` and `dump()` functions (powered by Symfony VarDumper) for development:

```php
dump( $embedding );  // Pretty-print a variable
dd( $result );       // Dump and die
```

### Error Logging

All errors are logged via `error_log()` with the prefix `[WC Semantic Search]`. Check your PHP error log for debugging:

```bash
tail -f /path/to/logs/php/error.log | grep "WC Semantic Search"
```

## License

GPL v2 or later. See [LICENSE](https://www.gnu.org/licenses/gpl-2.0.html).
