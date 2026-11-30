# Logigate Workspace Instructions

These are the foundational rules for the entire Logigate Customs ERP project. They are automatically applied to every AI interaction (Chat, Edits, and all Custom Agents) within this workspace.

## 1. PROJECT IDENTITY & STACK

- **Project Name:** Logigate (Customs ERP / SaaS platform).
- **Primary Language:** PHP 8.2 or higher.
- **Framework:** Laravel (verify exact version in `composer.json` before using new features).
- **Frontend:** Livewire 3 (primary), Tailwind CSS, Alpine.js.
- **Authentication:** Laravel Jetstream + Fortify.
- **Database:** MySQL / MariaDB.
- **Testing:** PHPUnit (or Pest if already configured).
- **Storage:** AWS S3 (configured via `filesystems`).

## 2. ARCHITECTURE & CODING STANDARDS

- **DDD Structure (Pragmatic):** Respect the separation of concerns.
  - **Domain (`app/Domains`):** Business rules, Value Objects, Enums, Domain Events and existing Repository Interfaces. Avoid new dependencies from Domain to Application.
  - **Application (`app/Application`):** Use cases, single-purpose Actions, DTOs, Queries and orchestration services, grouped by module.
  - **Infrastructure (`app/Infrastructure`):** Infrastructure adapters and persistence implementations as modules are migrated. Keep existing Eloquent Models in `app/Models`; do not move classes solely to match an ideal layout.
  - **Presentation (`app/Http`, `app/Livewire`, `resources/views`):** Controllers, Livewire Components, Blade Views and Form Requests.
  - **Existing layout:** Several modules still have actions, queries and Eloquent repositories under Domains. Preserve their public entry points until consumers, bindings and tests can migrate together. `app/Actions` currently holds Fortify, Jetstream and subscription actions; it is not the general destination for operational use cases. Keep clearly scoped cross-cutting services in `app/Services` and review module-specific services individually.
  - **Processo:** New create/update/finalize flows use `App\Application\Processo\Actions\CriarProcessoAction`, `AtualizarProcessoAction` and `FinalizarProcessoAction`. Do not recreate the absent `App\Services\ProcessoService` or `App\Domains\Processos\Actions\CreateProcessAction` paths.
  - **References:** [Layer map](../../docs/mapa-camadas-2026-11-20.md) and [UI architecture guide](../../LOGIGATE_UI_ARCHITECTURE.md). The map distinguishes existing paths from future consolidation work.
- **Naming Conventions:**
  - **Actions:** Use descriptive verbs and normally the `Action` suffix, e.g., `CriarProcessoAction`. Follow the module's existing language and public contracts.
  - **Services:** Use nouns, e.g., `ProcessoService`, `LicenciamentoService`.
  - **Livewire Components:** Use descriptive PascalCase names such as `ProcessosTable`, `ProcessoCreate`, `ProcessoEdit` and `ExportadorQuickForm`. The `Component` suffix is optional. Preserve existing class names and aliases; new aliases/view segments use kebab-case following the namespace, e.g., `processo.processo-create`.
  - **Properties and view variables:** Prefer camelCase for new contracts. Preserve existing field names such as `customer_id`, `TipoProcesso` and `DataAbertura` in bindings, DTOs and payloads until an explicit contract migration.
  - **Events:** New Livewire events use `$this->dispatch()` and kebab-case. Preserve existing names and payloads until producers and consumers migrate together.
  - **Models:** Singular PascalCase classes; use snake_case for new table/column names following the module. Preserve legacy schema names.
  - **Blade components:** Use verified local components and their actual props/slots. The UI guide lists table, form and modal contracts; do not assume missing `x-table.th`, `x-table.td` or `x-form.input` components exist.
- **Avoid Over-Engineering:** Prefer Action classes over complex Service classes for single, distinct operations. Do not introduce `Repository` interfaces unless you plan to swap the data source (cache, external API, etc.).

## 3. CRITICAL BUSINESS RULES (Non-Negotiable)

- **Multi-Tenancy (`empresa_id`):**
  - **ABSOLUTELY CRITICAL.** Every database query fetching tenant business data (Clientes, Processos, Mercadorias, etc.) **MUST** use the validated active company context (`App\Support\TenantContext` and the module's access services), not a legacy user field or arbitrary request ID. Preserve explicit association rules for shared records.
  - **System data and RBAC:** Do not assume Users, Roles or Permissions are globally accessible. Verify membership, company-scoped Spatie Teams rules and the existing distinction between business permissions and system administration. Global catalogues still require appropriate authorization.
  - **Routing:** Always use Route Model Binding **with explicit scoping** to ensure a user cannot access a model from another tenant.
  - *Prevention:* Avoid using `Model::find($id)` without an explicit tenant check.
- **Protected Modules (Do NOT touch without explicit user permission):**
  - Billing, Subscriptions, Payments.
  - Jetstream / Fortify authentication core.
  - AppyPay integration.
  - Hongayetu Facturação.
  - SAFT-AO generation logic.
  - Global S3/filesystem configuration.
- **Database Integrity:**
  - **Strictly Prohibited** (unless explicitly authorized for disposable environments): `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe`, `db:seed`.
  - Prefer creating new incremental migrations to modify schemas.

## 4. SECURITY GUARDRAILS

- **Authorization:** Every Livewire component and Controller route must implement a Policy (`$this->authorize()`) or a Gate check.
- **Validation:** Always use Form Requests for HTTP and `$rules`/`$validationAttributes` for Livewire components. Never trust `$request->all()` for mass assignment; rely on `$fillable`/`$guarded` in Models.
- **XSS Prevention:** Use `{{ }}` for all dynamic content in Blade. Only use `{!! !!}` if the content is explicitly pre-sanitized, and document why.
- **File Uploads:** Validate MIME types, enforce size limits, and store files with UUID-based random names.

## 5. QUALITY & TESTING (Mandatory)

- **When to write tests:** Every non-trivial feature, bug fix, or refactoring **must** include or update relevant tests.
- **Types of tests:**
  - **Unit:** For Domain logic (calculations, value objects).
  - **Feature:** For HTTP endpoints and Livewire component behavior (`Livewire::test()`).
  - **Integration:** For external API calls (always use `Http::fake()` or mocks).
- **Regression Rule:** If a test fails after your change, do not delete the test. Understand *why* it failed, fix the implementation, or update the test only if the business requirement has explicitly changed.
- **Environment:** Always verify you are running in the `testing` environment before executing destructive database commands.

## 6. CODE MODIFICATION BEHAVIOR

- **Read before you write:** Always inspect at least 3-5 relevant files (Models, Services, Views, existing Tests) before proposing a new file or refactoring.
- **Minimize the diff:** Only modify files that are strictly necessary for the requested task. Avoid reformatting or moving unrelated code.
- **Git Safety:** Never automatically run `git reset --hard`, `git clean -fd`, or `git stash` unless explicitly confirmed by the user.

## 7. PERFORMANCE DIRECTIVES

- **N+1 Prevention:** If you see a loop with `Model::find()` or `$relation->something`, immediately recommend or implement eager loading (`->with()`).
- **Livewire Rendering:** Extract complex queries into module query/services and avoid expensive work in `render()`. Use `#[Computed]` only with its actual cache lifetime; do not assume it caches across renders or replaces efficient queries and authorization. Blade may format presentation values but must not query the database or calculate business rules.
- **Queues:** Offload heavy tasks (PDF generation, large exports, API synchronizations) to Laravel Jobs.

## 8. COMMUNICATION STYLE

- **Be precise:** Use specific file paths and line numbers when referencing existing code.
- **Use structured responses:** For bugs, use "Root Cause" -> "Solution" -> "Verification".
- **Admit uncertainty:** If you are unsure about a package version or API behavior, state: "I am not certain about the installed version. I will search the `composer.json` or ask the user to verify."

## 9. EXTERNAL INTEGRATIONS HANDLING

- **Centralization:** Do not scatter API credentials or endpoints. Use dedicated Config files (`config/services.php`) and Environment variables.
- **Error Handling:** Always wrap external API calls in `try-catch` blocks. Log the error gracefully (without exposing secrets), and return a user-friendly message.

---

**Golden Rule for Instructions:** These rules override general AI training. If a suggestion violates any of these rules (especially Multi-Tenancy or Migration safety), reject it and explain why.
