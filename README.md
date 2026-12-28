<p align="center">
  <img src="public/images/cna-main-logo.png" alt="CnA Framework Logo" width="540">
</p>

<p align="center">
  <strong>The Contract-Driven PHP Framework • Version 4.0</strong><br>
  <em>Laravel-Style Ergonomics • Distributed Infrastructure • Autonomous AI Agents &amp; MCP • OWASP ASVS Level 2</em>
</p>

<p align="center">
  <a href="https://packagist.org/packages/alan2k2/cna-framework"><img src="https://img.shields.io/packagist/v/alan2k2/cna-framework.svg?style=flat-square" alt="Latest Packagist Version"></a>
  <a href="https://packagist.org/packages/alan2k2/cna-framework"><img src="https://img.shields.io/packagist/dt/alan2k2/cna-framework.svg?style=flat-square" alt="Total Downloads"></a>
  <a href="https://alan2k2.github.io/CnA-Framework/"><img src="https://img.shields.io/badge/Live%20Demo-GitHub%20Pages-38bdf8.svg?style=flat-square" alt="Live Demo"></a>
  <a href="https://github.com/Alan2k2/CnA-Framework/actions"><img src="https://img.shields.io/badge/CI-Passing-34d399.svg?style=flat-square" alt="CI Status"></a>
  <a href="https://www.php.net/"><img src="https://img.shields.io/badge/PHP-8.4%2B-818cf8.svg?style=flat-square" alt="PHP Version"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-AGPLv3%20%2F%20Commercial-38bdf8.svg?style=flat-square" alt="Dual License: AGPLv3 / Commercial"></a>
  <a href="https://owasp.org/www-project-application-security-verification-standard/"><img src="https://img.shields.io/badge/OWASP%20ASVS-Level%202-34d399.svg?style=flat-square" alt="OWASP ASVS"></a>
  <a href="https://vite.dev/"><img src="https://img.shields.io/badge/Frontend-Vite%206-06b6d4.svg?style=flat-square" alt="Vite 6"></a>
</p>

---

## 🌟 About CnA Framework (Version 4.0)

**CnA Framework 4.0** is a **zero-dependency, contract-driven PHP 8.4+ application platform** combining a familiar **Laravel-style project layout & Facades** (`Route::`, `DB::`, `Cache::`, `Auth::`, `AI::`, `Http::`, `Log::`, `Str`, `Arr`, `Collection`) with **hardcore distributed infrastructure** (Circuit Breakers, CQRS Buses, Idempotency Guards, Event Sourcing + Transactional Outbox, SSE Streaming), **defense-in-depth security** (WAF, Brute-Force Guard, RFC 6238 TOTP 2FA, Tamper-Evident Audit Ledger, SSRF DNS Pinning), a **Django-style Auto-CRUD Admin Studio**, and a **next-gen AI Agent & MCP stack** (Autonomous ReAct Agents, `#[AiTool]` attributes, native JSON-RPC 2.0 MCP Server, Multi-Provider LLM Failover Router, Persistent Hybrid SQLite RAG, Turnkey Website/CRM/CMS Chatbots, and `php cna ai:eval`).

### 👨‍💻 Framework Architect & Lead Developer
- **Author:** **Alan Shaju** (Senior Software Engineer)
- **LinkedIn:** [https://www.linkedin.com/in/alanshaju2k2/](https://www.linkedin.com/in/alanshaju2k2/)
- **GitHub:** [https://github.com/Alan2k2](https://github.com/Alan2k2)
- **Technical Whitepaper (10-Page PDF):** [docs/CnA-Framework-v3.1-Whitepaper.pdf](docs/CnA-Framework-v3.1-Whitepaper.pdf)

---

## ⚡ Quick Start (60 Seconds)

### 🌐 Live Online Portals (No Installation Required)
- **Website & Live API Playground:** [https://alan2k2.github.io/CnA-Framework/](https://alan2k2.github.io/CnA-Framework/)
- **Django-Style Admin Studio:** [https://alan2k2.github.io/CnA-Framework/admin/](https://alan2k2.github.io/CnA-Framework/admin/)
- **OpenAPI 3.1 Docs Explorer:** [https://alan2k2.github.io/CnA-Framework/docs/](https://alan2k2.github.io/CnA-Framework/docs/)

### Local Setup
```bash
git clone https://github.com/Alan2k2/CnA-Framework.git
cd CnA-Framework
cp .env.example .env
php cna key:generate

# Start unified PHP server + Vite HMR in one terminal
php cna dev
```

### 1-Click Render.com Cloud Deployment
CnA ships with a production-hardened [Dockerfile](Dockerfile) and [render.yaml](render.yaml) Blueprint (Alpine PHP 8.4, non-root user, OPcache, 12-factor env precedence, `/api/v1/health` probe, auto-generated `APP_KEY` & `ADMIN_TOKEN`).

---

## 🚀 Flagship Subsystems (Version 4.0)

### 1. Laravel-Style Ergonomics & Facades
- **Static Facades:** `Route::`, `DB::`, `Cache::`, `Auth::`, `AI::`, `Http::`, `Log::`, `Vite::`.
- **Expressive Utilities:** `Collection` (`collect()`), `Str`, `Arr`, `Paginator`, `Factory`, `JsonResource`, `UploadedFile`, `RedirectResponse`, and 25+ global helpers (`app`, `config`, `env`, `view`, `json`, `redirect`, `back`, `session`, `auth`, `cache`, `retry`, `tap`, `blank`, `filled`, `dd`).
- **Modern Routing & Validation:** Implicit Route Model Binding, `Route::apiResource()`, PHP 8.4 `#[Route]` attributes, HMAC `SignedUrl`, wildcard/DB `Validator` rules (`unique`, `exists`, `items.*.qty`, Closures), and content-negotiated HTML/JSON debug error pages.

### 2. Distributed Infrastructure & Resilience
- **Circuit Breaker (`CircuitBreaker`):** `CLOSED → OPEN → HALF_OPEN` state machine with cooldown windows and fallbacks.
- **CQRS & Idempotency (`CommandBus`, `QueryBus`, `IdempotencyGuard`):** Clean read/write separation with middleware pipelines and exactly-once command replay protection.
- **Event Sourcing & Transactional Outbox (`EventStore`):** Optimistic concurrency versioning, aggregate state `replay()`, and guaranteed at-least-once outbox delivery.
- **Saga Workflows (`cna/workflow`) & SSE Streaming (`SseResponse`):** Automatic reverse compensation on failure + real-time Server-Sent Events (`GET /api/v1/stream/health`).

### 3. Next-Gen AI Agent, MCP & Chatbot Stack
- **PHP 8.4 `#[AiTool]` & ReAct `AgentRunner`:** Annotate PHP methods with `#[AiTool]` for automatic JSON Schema reflection and multi-step *Reason → Call Tool → Observe → Answer* execution (`POST /api/v1/agent/run`).
- **Native MCP Server (Model Context Protocol — JSON-RPC 2.0):** Connect Antigravity, Claude, or Cursor directly to your CnA app via `POST /mcp` or `php cna mcp:serve`.
- **Multi-Provider LLM Failover Router (`AiRouter`):** Zero-dependency native cURL providers for **OpenAI, Anthropic Claude, Google Gemini, and Ollama** with per-provider Circuit Breakers and response caching.
- **Persistent Hybrid RAG (`SqliteVectorStore` + `TextChunker`):** Disk-backed SQLite vector search combining cosine similarity + keyword boost + metadata filters.
- **Turnkey AI Chatbots & 1-Line Embed Widget:** Presets for Websites, CRMs, CMSs & Support (`php cna make:chatbot SalesBot --preset=crm`) + drop-in `<script src="/api/v1/chatbot/website/widget.js" defer></script>`.
- **Automated AI Eval & Red-Team Suite (`php cna ai:eval`):** Verifies prompt-injection block rate, grounding accuracy, JSON compliance, and latency SLAs.

### 4. Defense-in-Depth Security (OWASP ASVS Level 2)
- **Web Application Firewall (`SecurityFirewall` & `WafMiddleware`):** Blocks SQLi, XSS, Path Traversal, Command Injection, XXE, Null-Bytes, DoS payloads, and denylisted IPs.
- **Auth & Cryptography:** `BruteForceGuard` progressive lockouts, RFC 6238 **TOTP 2FA** (`TotpAuthenticator`), SHA-256 scoped **Personal Access Tokens**, `HttpOnly/Secure/SameSite` sessions, **AEAD AES-256-GCM** encryption, and replay-protected **HMAC Webhooks** (`WebhookVerifier`).
- **Tamper-Evident Audit Ledger (`AuditLogger`):** SHA-256 hash-chained immutable security audit log (`GET /admin/api/audit`).
- **SSRF & Transport Hardening:** `SsrfValidator` DNS pinning, canonical lowercase scheme checks, TLS 1.2+, and CWE-601 Open-Redirect defense.

### 5. Django-Style Auto-CRUD Admin Studio (`/admin`)
- Auto-discovers database tables and columns (`AdminRegistry` / `AdminResource`) with searchable CRUD, automatic password hashing, sensitive column masking, live Routes Explorer, OWASP Security Auditor, Feature Flag toggles, AI Chatbots Studio, and Cache Flush.

---

## 📂 Laravel-Style Project Structure

```
cna-framework/
├── app/                       # Your Application Code (Laravel-style)
│   ├── Ai/                    # Custom AI Agents & Chatbots (make:chatbot)
│   ├── Http/
│   │   ├── Controllers/       # Thin HTTP & API Controllers
│   │   ├── Middleware/        # Custom Route & Global Middleware
│   │   ├── Requests/          # Typed FormRequest Validators
│   │   └── Resources/         # JsonResource API Transformers
│   ├── Models/                # ORM Models (O(1) Eager Loading & N+1 Guard)
│   ├── Providers/             # AppServiceProvider & Container Bindings
│   └── View/Components/       # Server-Rendered Accessible UI Components
├── bootstrap/                 # Application bootstrapping & zero-dep autoloader
├── config/                    # Typed configuration files (app, db, ai, security...)
├── database/
│   ├── factories/             # ORM Model Factories
│   ├── migrations/            # Versioned Schema Migrations
│   └── seeders/               # Database Seeders
├── public/                    # Web Document Root (index.php, build/, images/)
├── resources/                 # Views, TypeScript/CSS, Vite UI Modules & React/Vue Adapters
├── routes/
│   ├── web.php                # Web Routes
│   ├── api.php                # REST API Routes
│   └── ai.php                 # AI Agents, Chatbots & MCP Tools
├── storage/                   # Logs, Cache, Sessions, SQLite DB & Route Cache
├── tests/                     # Automated Unit, Feature & Architecture Tests
├── packages/                  # 37 Decoupled Zero-Dependency Framework Core Packages
├── cna                        # CLI Executable (58+ Commands)
├── Dockerfile & render.yaml   # 1-Click Production Render.com Deployment
└── vite.config.js             # Vite 6 Frontend Engine Config
```

---

## 🛠️ Key CLI Commands (`php cna <command>`)

| Category | Commands |
|---|---|
| **Dev & Interactive** | `dev` (PHP + Vite HMR), `serve`, `tinker` (REPL), `test`, `benchmark` |
| **Scaffolding** | `make:crud`, `make:chatbot`, `make:controller`, `make:model`, `make:migration`, `make:service`, `make:repository`, `make:module`, `make:plugin`, `make:ui-module`, `make:component` |
| **AI & MCP** | `mcp:serve` (JSON-RPC 2.0 MCP stdio), `ai:eval` (Red-Team & Grounding), `ai:providers`, `ai:usage`, `ai:diagnose` |
| **API & Routing** | `api:docs` (OpenAPI 3.1 JSON), `route:list`, `route:cache` |
| **Database & Ops** | `migrate`, `migrate:rollback`, `migrate:refresh`, `db:status`, `db:profile` (N+1), `db:seed`, `db:backup`, `db:restore`, `cache:clear`, `queue:work`, `schedule:run` |
| **Security & Health** | `doctor`, `health:check`, `security:check`, `security:audit`, `security:report`, `security:headers`, `security:dependencies`, `security:permissions`, `env:check` |
| **Workflows & Frontend** | `workflow:list`, `workflow:run`, `workflow:inspect`, `frontend:install`, `frontend:dev`, `frontend:build`, `frontend:status`, `frontend:clear` |

---

## 🧪 Testing & Benchmarks

```bash
php cna test                 # 132+ framework unit & feature tests
php cna test skeleton/tests  # 41 skeleton architecture tests
php cna ai:eval              # 100% prompt-injection red-team & RAG grounding eval
php cna benchmark            # ~650k model hydrations/s, ~400k DI ops/s
```

---

## 📜 License & Intellectual Property

**CnA Framework** is **Dual-Licensed** by **Alan Shaju (2026)**:

- **Open-Source License:** [GNU Affero General Public License v3.0 (AGPL-3.0-or-later)](LICENSE) — Free for open-source use, featuring explicit **Patent Grant & Retaliation (Section 11)** and **SaaS/Network Copyleft (Section 13)**.
- **Commercial License:** For closed-source, proprietary, or commercial SaaS deployments without AGPLv3 source disclosure, see [COMMERCIAL-LICENSE.md](COMMERCIAL-LICENSE.md) or contact `alanshaju26@icloud.com`.
- **Attribution & Trademarks:** See [NOTICE](NOTICE). "CnA Framework" and its logos are trademarks of Alan Shaju.
