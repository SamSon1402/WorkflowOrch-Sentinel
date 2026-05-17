# WorkflowOrch-Sentinel

Browser-RPA orchestrator that runs parsed workflows across many supplier portals in parallel — with per-portal queue isolation, circuit breakers, layout-drift detection, exception classification, and adaptive retry. Built for the case where one customer is processing £40K/month across 8+ portals and a single broken supplier site can't be allowed to take everything else down with it.

Same stack as ScreenFlow-Replay: **Laravel 11 (PHP 8.3)** + **Next.js 15 (App Router, TS strict)**, with the queue layer doing the heavy lifting and an AI orchestration seam for the parts where humans normally have to intervene.

This is a focused slice — the patterns and the contract, not a full product. Anything mocked is marked with `// TODO:` so it's never claiming more than it has.

---

## Why this is structured the way it is

Three observations from Rivulo's public posts shaped the design:

1. **"Real operations are messy"** (Mike's hire post). Supplier portals are unreliable in different ways — captcha here, layout drift there, surprise modal somewhere else. So the design centres on an *exception taxonomy* with one canonical handler per type, not a generic try/catch.

2. **One customer hit £40-50K/month across 8 portals.** That means concurrency-per-tenant and concurrency-per-portal both matter, and they need to be tuned independently. Per-portal queues isolate failure blast radius; a flaky supplier can't starve work for healthy ones.

3. **Heavy AI orchestration with multiple models.** The cheap classifications (is this drift severe? is this a captcha?) shouldn't pay Sonnet rates. The hard recoveries should. Same `ModelRouter` pattern as ScreenFlow-Replay, retuned for this workload.

## Architecture

```
              ┌────────────────────────────────────────────────────────┐
              │ POST /v1/purchase-orders     (tenant submits work)     │
              └────────────────────┬───────────────────────────────────┘
                                   ▼
              ┌────────────────────────────────────────────────────────┐
              │ OrchestratorEngine                                     │
              │   • Idempotency check (external_id)                    │
              │   • PortalCircuitBreaker.gate()                        │
              │   • Resolve workflow template for this portal          │
              │   • Create Run, dispatch ExecuteRunJob → portal queue  │
              └────────────────────┬───────────────────────────────────┘
                                   ▼
        portal:brammer   portal:howden   portal:rs   portal:cromwell  ...
        (each its own Redis queue, with its own concurrency limit)
                                   │
                                   ▼
              ┌────────────────────────────────────────────────────────┐
              │ RunExecutor   (one Run, one worker, isolated)          │
              │                                                        │
              │   for each step:                                       │
              │     ElementResolver.resolve()                          │
              │       └─ DriftDetector → ModelRouter (haiku/local-sLM) │
              │     BrowserSession.execute()                           │
              │     on exception:                                      │
              │       ExceptionClassifier.classify()                   │
              │         ├─ captcha       → escalate (human queue)      │
              │         ├─ login_expired → re-auth, retry once         │
              │         ├─ popup         → prefix dismiss, retry       │
              │         ├─ rate_limit    → exponential backoff         │
              │         ├─ drift         → re-anchor via Opus, retry   │
              │         └─ unknown_dom   → escalate                    │
              │     CostTracker.record(); broadcast RunStepCompleted   │
              └────────────────────────────────────────────────────────┘
```

## What's here

**Backend** (`/backend`)
- `routes/api.php` — REST surface; `routes/channels.php` — private run channel
- 5 controllers, 3 form requests, 4 API resources
- 5 models, 5 migrations, 5 enums (incl. state machines on `RunStatus` and `PortalStatus`)
- `OrchestratorEngine`, `RunExecutor`, `PortalCircuitBreaker`, `RetryPolicy`, `DriftDetector`, `ExceptionClassifier`
- AI layer: `ModelRouter` (with budget guardrail + tier downgrade), `RecoveryPlanner`, `DriftClassifier`
- Browser layer: `BrowserSession`, `ElementResolver`
- Telemetry: `CostTracker`, `PortalHealthService`
- 2 queued jobs, 4 broadcast events
- 3 custom exception types
- 1 feature test sketching the contract

**Frontend** (`/frontend`)
- Live control-tower view subscribed to run channel over Reverb
- `PortalGrid`, `EventStream`, `CostTelemetry` components
- Same typed-client / Server-Component-first pattern as project 1

## What's mocked

- `BrowserSession` returns canned outcomes (every 6th step throws a random exception type). Real version drives Playwright.
- AI driver indirection (`mock` / `anthropic`) is identical to ScreenFlow-Replay's — same pattern, separate codebase.
- `PortalHealthService::driftScore()` returns last-stored value; the recompute path is sketched.

## Running locally

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
# Each portal gets its own worker pool — one redis-queue per portal:
php artisan queue:work redis --queue=portal:default,portal:brammer,portal:howden,portal:rs,portal:cromwell,portal:msc &
php artisan reverb:start &
php artisan serve

cd ../frontend
pnpm install && pnpm dev
```

## Why the design choices land where they do

- **Per-portal queues, not one big queue**: when Brammer goes down at 3am, work for the seven healthy portals must keep flowing. Redis tagged queues are the cheap way to get that isolation.
- **Circuit breaker per portal**: when failures cluster, hammering the supplier site harder makes things worse — both for you (cost, latency) and them (you might get IP-banned). Open the circuit, probe occasionally, half-open, close. The same pattern banks use for downstream payment providers.
- **Exception taxonomy, not generic retry**: the right response to a captcha (escalate) is the opposite of the right response to a popup (dismiss + retry). A single retry policy makes both wrong.
- **Drift score is its own concern**: it's tempting to bury this in the executor. Pulled out because the threshold and the model used to score it are the two knobs that move the needle on cost-per-run.
- **Idempotency on PO external_id**: customer ERPs retry their webhooks. Without this, you double-order. Cheap to add, painful to retrofit.

— Sam (sameer.mavle@gmail.com · github.com/SamSon1402)
