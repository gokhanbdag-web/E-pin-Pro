# Commercial readiness — E-pin-Pro

Status: not ready for commercial release. Seven-stage foundation is not equivalent to seven completed production modules. Update this file with every relevant PR, recording test evidence and unresolved risks. Never mark a feature complete solely because PHP lint passes.

## Existing foundations
- Clean/demo installer modes; supplier registry and encrypted credentials; catalog preview and draft import; manual quote sync and history; hierarchical markup and manual FX; paid-order job queue and adapter contracts; multi-provider candidate ranking and admin preview.
- No real supplier adapter, purchase worker, automatic supplier delivery or live end-to-end verification yet.
- Routing prioritizes explicit opt-in mapping priority, then converted cost, then mapping ID. Candidate ranking is not purchase authorization.

## Release backlog (all open)
### A. Data integrity and supplier onboarding
- [ ] Real provider documentation, sandbox credentials, capability matrix, secure provider-specific configuration, connection/balance checks, enable/disable lifecycle.
- [ ] Explicit catalog mapping to existing products and variants, cross-provider deduplication, category mapping, bulk import, pagination, image rights and safe media ingestion.
- [ ] Clean/demo seed isolation, demo reset and navigation checks, realistic licensed product images, no fabricated inventory.
- [ ] Backup/restore allowlists for every supplier table, encryption key preservation, migration upgrade/rollback recovery and retention policy.

#### A progress (partial)
- Implemented registered-adapter enablement after a recent successful test, balance capability contract and admin actions, repeated connection-test fix.
- Implemented explicit linking of a verified external catalog ID to an existing draft product, idempotent mapping and duplicate external-ID rejection. Fake-provider MySQL tests extended.
- Backup implementation dynamically enumerates all InnoDB tables; no static allowlist exists. Added supplier schema and populated catalog backup/restore roundtrip assertions, including encrypted credentials and binary external IDs; PR #10 CI passed (run 47027590763). Other supplier tables still need populated fixtures and recovery tests.
- PR #9 CI passed (run 47027319720). Added variant link storage with ownership validation, category rules for draft import, filtered 50-row catalog preview, and integration assertions (PR #11 CI passed, run 47070906352). Variant mappings are excluded from simple-product pricing, routing and fulfillment until variant-aware execution is implemented.
- Added explicit cross-page bulk IDs (200 unique items maximum), disabled automatic remote image assignment for new imports, and blocked legacy demo seeding on explicit clean/demo installations. Extended fake-provider integration assertions; CI pending. Existing images are preserved; licensed local media ingestion, legacy demo reset and navigation tests remain open.
- Still open: real provider credentials/docs and adapter verification, variant-aware pricing/fulfillment, provider-side pagination, persistent cross-page selection UX, safe local media ingestion and rights, demo reset/navigation, populated quote/pricing/fulfillment backup fixtures and recovery. A is not complete.
### B. Pricing and stock
- [ ] Scheduled or reliable worker-driven quote sync with backoff, monitoring, freshness limits, concurrency and rate limiting.
- [ ] Automatic FX feed, stale-rate protection, currency precision and exact decimal arithmetic, tax/payment fee aware minimum profit, configurable rounding.
- [ ] Bulk repricing, rule editing UX, price history pagination, checkout price snapshots and stock reservation/availability gates.
- [ ] MySQL integration tests for quote sync, margin precedence, FX expiry, concurrent updates and routing.

### C. Paid fulfillment and fallback
- [ ] Explicit fulfillment source per product/variant and order item snapshot; preserve local inventory path; avoid queueing locally delivered items.
- [ ] Durable job worker with atomic claims, leases, attempts and immutable provider/request identity; automatic recovery after callback/worker crash.
- [ ] Fresh quote, stock, balance and maximum total cost checks before purchase, net order revenue after discounts/fees; enforce provider atomic cost cap.
- [ ] Real provider idempotency and lookup semantics; unknown outcomes reconcile before retry; definitive no-charge rejection required for fallback.
- [ ] Multiple attempt ledger per item, provider priority/cost routing integrated into worker, safe alternate provider selection; no fallback on timeout or ambiguous status.
- [ ] Encrypted code persistence, atomic delivery into customer order, quantity/duplicate validation, customer access controls, no secrets in logs.
- [ ] Refund/purchase mutual exclusion, partial delivery, manual review, reconciliation and audited retry controls.
- [ ] Database integration and fake-provider tests for paid/unpaid/refunded orders, concurrency, crash recovery, duplicate callbacks, timeout, rejection, fallback, delivery and refund races.

### D. Product release and operations
- [ ] Browser tests for installer, admin, mobile storefront, checkout, order history and code reveal.
- [ ] Payment sandbox end-to-end PayTR/iyzico, callbacks, duplicate charge and refund verification.
- [ ] Security review (authorization, CSRF, SSRF, XSS, SQL injection, secrets, rate limits, deployment exposure), performance/load and failure recovery tests.
- [ ] Verify live demo deploy commit and migrations, webhook delivery logs, health checks, clean server files and rollback procedure.
- [ ] Installation/update documentation, supported PHP/MySQL versions, provider setup guides, license/third-party assets review, demo credentials and sales claims.
- [ ] Final release acceptance: all critical items resolved, CI and integration tests green, staging/live smoke tests recorded, no real charges without explicit authorization.

## Order of work
A -> B -> C -> D. Provider access is a dependency for real integration, but fake-provider tests and internal safeguards can proceed first.
