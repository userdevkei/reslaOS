# Patch 1/5 — FND-03 Workflow, approvals & events

    php artisan migrate          # database/migrations/tenant/2026_11_23_000500_create_workflow_tables.php
    php artisan access:sync      # tasks.*, events.* permissions
    php artisan optimize:clear

Scheduler adds `outbox:work` (every minute) and `tasks:escalate` (every 15 min). Queue worker must run for emails:
`php artisan queue:work` (production: Supervisor).

## What you get
- **Configurable state machines** — `config/workflows.php → definitions`, run by `App\Services\Workflow\WorkflowEngine`:
  states, transitions (from/to, permission, note required, maker-checker, guards), history (append-only table with DB
  triggers), generic endpoint `POST /workflow/{workflow}/{id}/{transition}` and a drop-in panel
  `@include('workflow.panel', ['subject' => $x, 'workflow' => 'key'])` (state, actions, approval steps, history).
- **Multi-level approvals** (DEC-03 matrix): levels chosen by amount (KES), each level its own permission; the
  approver's role limit must cover the amount; different person per level (maker-checker); super admin exempt and
  their own submissions approved in one step.
- **Tasks with SLA** — My tasks page (+ sidebar count): assigned to a person or a permission queue; due dates by type
  (config `sla_hours`); overdue tasks escalate every 24 h up to level 3 (assignee/queue, holders of
  `tasks.escalations`, then super admins). Manual tasks, take/complete/reassign/cancel.
- **Notifications** — bell in the top bar (unread count, latest 8, mark all read), Notifications page; the same
  messages by email (queued, sent only after the DB commit, from the configured sender).
- **Transactional outbox / event bus** — events are written in the same transaction as the change; `outbox:work`
  delivers them to handlers in `config/events.php` (wildcards); every event × handler tracked so retries never repeat
  a successful handler; exponential back-off; dead letters after 8 attempts with an alert; Administration → Event queue
  (filter, view payload/handlers/errors, retry one or all). Built-in handler: structured log of every event.

## Wired into existing modules
| Module | Tasks | Events |
|---|---|---|
| LPOs | approval task to `purchase_orders.approve` holders whose limit covers the amount; closed on approve/return/cancel | submitted, approved, returned, cancelled, closed, partially_received, received |
| Stock documents | approval task (adjustment/count/opening); "receive transfer" task for the destination branch (`stock.transfer_receive`, 72 h SLA) | stock_document.posted/returned/cancelled, transfer.dispatched/received/received_short |
| Reservations | — | stock.reserved, released, reservation_expired, issued |
| Supersessions | verification task to `supersessions.verify` | supersession.verified |
Requesters are notified when someone else approves or returns their document.
