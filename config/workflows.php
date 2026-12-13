<?php

/*
 | FND-03 workflow settings and state-machine definitions (App\Services\Workflow\WorkflowEngine).
 |
 | Definition keys:
 |   label, model, state_column (kept in sync on the model), initial, route (named route for links), event (event prefix),
 |   approval_sla_hours, states: [key => [label, tone, task?: [type, title (":label" = subject), permission, sla_hours]]],
 |   transitions: [key => [label, from[], to, permission, requires_note?, maker_checker?, guard? [Class, method],
 |                         approval? [amount: attribute|[Class, method], levels: [[label, permission, min_amount]]],
 |                         approves?|rejects? (decide the open approval), past? (wording in notifications)]]
 |
 | Multi-level approvals: levels apply when the amount (KES) is ≥ min_amount; each level needs its own permission and
 | the approver's value limit (Roles → Limit) must cover the amount. Definitions are added by the modules that use them.
 */
return [

    // Default SLA (hours) by task type; a definition/state may override it.
    'sla_hours' => [
        'default'          => 24,
        'approval'         => 24,
        'receive_transfer' => 72,
        'document_expiry'  => 168,
        'incident'         => 4,
        'follow_up'        => 48,
        'manual'           => 72,
    ],

    'escalation' => [
        'permission'   => 'tasks.escalations',   // also notified when a task breaches its SLA
        'repeat_hours' => 24,                    // escalate again every N hours while overdue
        'max_level'    => 3,                     // the last level also notifies super admins
    ],

    // Super admins' own submissions are approved in the same step (no second person).
    'admin_auto_approve' => true,

    // Also email notifications (queued, sent after commit) — the bell always gets them.
    'email_notifications' => env('WORKFLOW_EMAILS', true),

    'definitions' => [

        // M006 supplier onboarding: draft → pending (approval) → approved; suspend / block with a reason.
        'supplier_onboarding' => [
            'label'        => 'Supplier onboarding',
            'model'        => \App\Models\Supplier::class,
            'state_column' => 'status',
            'initial'      => 'draft',
            'route'        => 'suppliers.show',
            'event'        => 'supplier',
            'approval_sla_hours' => 48,
            'states' => [
                'draft'     => ['label' => 'Draft', 'tone' => ''],
                'pending'   => ['label' => 'Pending approval', 'tone' => 'warning'],
                'approved'  => ['label' => 'Approved', 'tone' => 'success'],
                'suspended' => ['label' => 'Suspended', 'tone' => 'warning'],
                'blocked'   => ['label' => 'Blocked', 'tone' => 'danger'],
            ],
            'transitions' => [
                'submit'    => ['label' => 'Submit for approval', 'from' => ['draft'], 'to' => 'pending', 'permission' => 'suppliers.manage',
                                'guard' => [\App\Services\Suppliers\SupplierService::class, 'submitBlocker'],
                                'approval' => ['levels' => [['label' => 'Approve supplier', 'permission' => 'suppliers.approve']]]],
                'approve'   => ['label' => 'Approve', 'from' => ['pending'], 'to' => 'approved', 'permission' => 'suppliers.approve', 'approves' => true, 'past' => 'approved',
                                'guard' => [\App\Services\Suppliers\SupplierService::class, 'approveBlocker']],
                'reject'    => ['label' => 'Return', 'from' => ['pending'], 'to' => 'draft', 'permission' => 'suppliers.approve', 'rejects' => true, 'requires_note' => true, 'past' => 'returned'],
                'suspend'   => ['label' => 'Suspend', 'from' => ['approved'], 'to' => 'suspended', 'permission' => 'suppliers.approve', 'requires_note' => true],
                'reinstate' => ['label' => 'Reinstate', 'from' => ['suspended'], 'to' => 'approved', 'permission' => 'suppliers.approve', 'maker_checker' => true,
                                'guard' => [\App\Services\Suppliers\SupplierService::class, 'approveBlocker']],
                'block'     => ['label' => 'Block', 'from' => ['draft', 'pending', 'approved', 'suspended'], 'to' => 'blocked', 'permission' => 'suppliers.approve', 'requires_note' => true],
                'unblock'   => ['label' => 'Unblock (back to draft)', 'from' => ['blocked'], 'to' => 'draft', 'permission' => 'suppliers.approve', 'requires_note' => true, 'maker_checker' => true],
            ],
        ],

        // M011 credit limit / terms change: approval by requested limit; approval applies the new terms.
        'credit_request' => [
            'label'        => 'Credit request',
            'model'        => \App\Models\CustomerCreditRequest::class,
            'state_column' => 'status',
            'initial'      => 'draft',
            'route'        => 'credit-requests.show',
            'event'        => 'customer.credit',
            'states' => [
                'draft'     => ['label' => 'Draft', 'tone' => ''],
                'pending'   => ['label' => 'Pending approval', 'tone' => 'warning'],
                'approved'  => ['label' => 'Approved', 'tone' => 'success'],
                'rejected'  => ['label' => 'Rejected', 'tone' => 'danger'],
                'cancelled' => ['label' => 'Cancelled', 'tone' => ''],
            ],
            'transitions' => [
                'submit'  => ['label' => 'Submit', 'from' => ['draft'], 'to' => 'pending', 'permission' => 'customers.credit_request', 'hidden' => true,
                              'approval' => ['amount' => 'requested_limit', 'levels' => 'sales.credit_levels']],
                'approve' => ['label' => 'Approve', 'from' => ['pending'], 'to' => 'approved', 'permission' => 'customers.credit_approve', 'approves' => true, 'past' => 'approved',
                              'after' => [\App\Services\Customers\CustomerService::class, 'applyCredit']],
                'reject'  => ['label' => 'Reject', 'from' => ['pending'], 'to' => 'rejected', 'permission' => 'customers.credit_approve', 'rejects' => true, 'requires_note' => true, 'past' => 'rejected'],
                'cancel'  => ['label' => 'Withdraw', 'from' => ['pending'], 'to' => 'cancelled', 'permission' => 'customers.credit_request', 'requires_note' => true],
            ],
        ],

        // M007 quotation: discount/floor approval, sent copy frozen, line-level acceptance, versions on revision.
        'quotation' => [
            'label'        => 'Quotation',
            'model'        => \App\Models\Quotation::class,
            'state_column' => 'status',
            'initial'      => 'draft',
            'route'        => 'quotations.show',
            'event'        => 'quotation',
            'approval_sla_hours' => 8,
            'states' => [
                'draft'              => ['label' => 'Draft', 'tone' => ''],
                'pending_approval'   => ['label' => 'Pending approval', 'tone' => 'warning'],
                'approved'           => ['label' => 'Ready to send', 'tone' => 'info'],
                'sent'               => ['label' => 'Sent', 'tone' => 'info'],
                'partially_accepted' => ['label' => 'Partly accepted', 'tone' => 'success'],
                'accepted'           => ['label' => 'Accepted', 'tone' => 'success'],
                'closed'             => ['label' => 'Closed', 'tone' => ''],
                'declined'           => ['label' => 'Declined', 'tone' => 'danger'],
                'expired'            => ['label' => 'Expired', 'tone' => ''],
                'cancelled'          => ['label' => 'Cancelled', 'tone' => ''],
                'superseded'         => ['label' => 'Revised', 'tone' => ''],
            ],
            'transitions' => [
                'finalise' => ['label' => 'Finalise', 'from' => ['draft'], 'to' => 'approved', 'permission' => 'quotations.create',
                               'guard' => [\App\Services\Sales\QuotationService::class, 'finaliseBlocker']],
                'submit'   => ['label' => 'Submit for discount approval', 'from' => ['draft'], 'to' => 'pending_approval', 'permission' => 'quotations.create',
                               'guard' => [\App\Services\Sales\QuotationService::class, 'submitBlocker'],
                               'approval' => ['amount' => [\App\Services\Sales\QuotationService::class, 'approvalAmount'], 'levels' => 'sales.quotation.discount_levels']],
                'approve'  => ['label' => 'Approve prices', 'from' => ['pending_approval'], 'to' => 'approved', 'permission' => 'quotations.approve', 'approves' => true, 'past' => 'approved',
                               'guard' => [\App\Services\Sales\QuotationService::class, 'approveBlocker']],
                'reject'   => ['label' => 'Return', 'from' => ['pending_approval'], 'to' => 'draft', 'permission' => 'quotations.approve', 'rejects' => true, 'requires_note' => true, 'past' => 'returned'],
                'send'     => ['label' => 'Send to customer', 'from' => ['approved'], 'to' => 'sent', 'permission' => 'quotations.create',
                               'guard' => [\App\Services\Sales\QuotationService::class, 'sendBlocker'],
                               'after' => [\App\Services\Sales\QuotationService::class, 'onSent']],
                'accept'         => ['label' => 'Accepted', 'from' => ['sent', 'partially_accepted'], 'to' => 'accepted', 'permission' => 'quotations.accept', 'hidden' => true],
                'accept_partial' => ['label' => 'Partly accepted', 'from' => ['sent', 'partially_accepted'], 'to' => 'partially_accepted', 'permission' => 'quotations.accept', 'hidden' => true],
                'close'    => ['label' => 'Close remaining lines', 'from' => ['partially_accepted'], 'to' => 'closed', 'permission' => 'quotations.accept', 'requires_note' => true,
                               'after' => [\App\Services\Sales\QuotationService::class, 'closeRemaining']],
                'decline'  => ['label' => 'Customer declined', 'from' => ['sent'], 'to' => 'declined', 'permission' => 'quotations.create', 'requires_note' => true,
                               'after' => [\App\Services\Sales\QuotationService::class, 'closeRemaining']],
                'expire'   => ['label' => 'Expire', 'from' => ['approved', 'sent', 'pending_approval'], 'to' => 'expired', 'permission' => 'quotations.create', 'hidden' => true,
                               'after' => [\App\Services\Sales\QuotationService::class, 'closeRemaining']],
                'cancel'   => ['label' => 'Cancel', 'from' => ['draft', 'pending_approval', 'approved', 'sent'], 'to' => 'cancelled', 'permission' => 'quotations.create', 'requires_note' => true],
                'revise'   => ['label' => 'Revise (new version)', 'from' => ['pending_approval', 'approved', 'sent', 'expired', 'declined'], 'to' => 'superseded', 'permission' => 'quotations.create', 'hidden' => true],
            ],
        ],

        // M008 sales order: created from accepted quote lines; credit check on confirmation; allocation via reservations.
        'sales_order' => [
            'label'        => 'Sales order',
            'model'        => \App\Models\SalesOrder::class,
            'state_column' => 'status',
            'initial'      => 'draft',
            'route'        => 'orders.show',
            'event'        => 'sales_order',
            'approval_sla_hours' => 4,
            'states' => [
                'draft'            => ['label' => 'Draft', 'tone' => ''],
                'pending_approval' => ['label' => 'Credit approval', 'tone' => 'warning'],
                'confirmed'        => ['label' => 'Confirmed', 'tone' => 'info'],
                'completed'        => ['label' => 'Completed', 'tone' => 'success'],
                'closed'           => ['label' => 'Closed short', 'tone' => ''],
                'cancelled'        => ['label' => 'Cancelled', 'tone' => 'danger'],
            ],
            'transitions' => [
                'confirm'  => ['label' => 'Confirm order', 'from' => ['draft'], 'to' => 'confirmed', 'permission' => 'orders.create',
                               'guard' => [\App\Services\Sales\SalesOrderService::class, 'confirmBlocker'],
                               'after' => [\App\Services\Sales\SalesOrderService::class, 'onConfirmed']],
                'submit'   => ['label' => 'Submit for credit approval', 'from' => ['draft'], 'to' => 'pending_approval', 'permission' => 'orders.create',
                               'guard' => [\App\Services\Sales\SalesOrderService::class, 'submitBlocker'],
                               'approval' => ['amount' => [\App\Services\Sales\SalesOrderService::class, 'creditExcess'], 'levels' => 'sales.order.credit_levels']],
                'approve'  => ['label' => 'Approve credit', 'from' => ['pending_approval'], 'to' => 'confirmed', 'permission' => 'orders.credit_approve', 'approves' => true, 'past' => 'approved',
                               'after' => [\App\Services\Sales\SalesOrderService::class, 'onConfirmed']],
                'reject'   => ['label' => 'Return', 'from' => ['pending_approval'], 'to' => 'draft', 'permission' => 'orders.credit_approve', 'rejects' => true, 'requires_note' => true, 'past' => 'returned'],
                'complete' => ['label' => 'Complete', 'from' => ['confirmed'], 'to' => 'completed', 'permission' => 'orders.deliver', 'hidden' => true],
                'close'    => ['label' => 'Close short', 'from' => ['confirmed'], 'to' => 'closed', 'permission' => 'orders.cancel', 'requires_note' => true,
                               'guard' => [\App\Services\Sales\SalesOrderService::class, 'closeBlocker'],
                               'after' => [\App\Services\Sales\SalesOrderService::class, 'onClosed']],
                'cancel'   => ['label' => 'Cancel order', 'from' => ['draft', 'pending_approval', 'confirmed'], 'to' => 'cancelled', 'permission' => 'orders.cancel', 'requires_note' => true,
                               'guard' => [\App\Services\Sales\SalesOrderService::class, 'cancelBlocker'],
                               'after' => [\App\Services\Sales\SalesOrderService::class, 'onClosed']],
            ],
        ],

        // M018 workshop job card — 1 check in · 2 troubleshoot · 3 estimate · 4 authorise · 5 log job (work) · 6 finish (QC → invoice → release → gate).
        'service_job' => [
            'label'        => 'Job card',
            'model'        => \App\Models\ServiceJob::class,
            'state_column' => 'status',
            'initial'      => 'booked',
            'route'        => 'workshop.jobs.show',
            'event'        => 'service_job',
            'states' => [
                'booked'                 => ['label' => 'Booked (not arrived)', 'tone' => ''],
                'troubleshooting'        => ['label' => 'Troubleshooting', 'tone' => 'info'],
                'estimating'             => ['label' => 'Preparing estimate', 'tone' => 'info'],
                'awaiting_authorisation' => ['label' => 'Awaiting customer', 'tone' => 'warning'],
                'authorised'             => ['label' => 'Authorised', 'tone' => 'info'],
                'in_progress'            => ['label' => 'Work in progress', 'tone' => 'info'],
                'on_hold'                => ['label' => 'On hold', 'tone' => 'warning'],
                'quality_check'          => ['label' => 'Finishing — quality check', 'tone' => 'warning'],
                'ready'                  => ['label' => 'Ready for release', 'tone' => 'success'],
                'released'               => ['label' => 'Released', 'tone' => 'success'],
                'cancelled'              => ['label' => 'Cancelled', 'tone' => 'danger'],
            ],
            'transitions' => [
                'check_in'      => ['label' => 'Check in', 'from' => ['booked'], 'to' => 'troubleshooting', 'permission' => 'workshop.manage', 'hidden' => true],
                'findings_done' => ['label' => 'Troubleshooting done — prepare estimate', 'from' => ['troubleshooting'], 'to' => 'estimating', 'permission' => 'workshop.technician',
                                    'guard' => [\App\Services\Workshop\WorkshopService::class, 'findingsBlocker'], 'after' => [\App\Services\Workshop\WorkshopService::class, 'onFindingsDone']],
                'send_estimate' => ['label' => 'Estimate ready — ask customer', 'from' => ['estimating'], 'to' => 'awaiting_authorisation', 'permission' => 'workshop.manage',
                                    'guard' => [\App\Services\Workshop\WorkshopService::class, 'estimateBlocker'], 'after' => [\App\Services\Workshop\WorkshopService::class, 'onEstimateSent']],
                'revise'        => ['label' => 'Revise estimate', 'from' => ['awaiting_authorisation'], 'to' => 'estimating', 'permission' => 'workshop.manage'],
                'authorise'     => ['label' => 'Customer authorised', 'from' => ['awaiting_authorisation'], 'to' => 'authorised', 'permission' => 'workshop.manage', 'hidden' => true],
                'start'         => ['label' => 'Log job — start work', 'from' => ['authorised'], 'to' => 'in_progress', 'permission' => 'workshop.technician',
                                    'guard' => [\App\Services\Workshop\WorkshopService::class, 'startBlocker'], 'after' => [\App\Services\Workshop\WorkshopService::class, 'onStarted']],
                'hold'          => ['label' => 'Put on hold', 'from' => ['in_progress'], 'to' => 'on_hold', 'permission' => 'workshop.technician', 'requires_note' => true,
                                    'after' => [\App\Services\Workshop\WorkshopService::class, 'onHold']],
                'resume'        => ['label' => 'Resume', 'from' => ['on_hold'], 'to' => 'in_progress', 'permission' => 'workshop.technician'],
                'submit_qc'     => ['label' => 'Finish job — to quality check', 'from' => ['in_progress'], 'to' => 'quality_check', 'permission' => 'workshop.technician',
                                    'guard' => [\App\Services\Workshop\WorkshopService::class, 'qcBlocker'], 'after' => [\App\Services\Workshop\WorkshopService::class, 'onQcRequested']],
                'qc_pass'       => ['label' => 'QC passed', 'from' => ['quality_check'], 'to' => 'ready', 'permission' => 'workshop.qc', 'hidden' => true],
                'qc_fail'       => ['label' => 'QC failed', 'from' => ['quality_check'], 'to' => 'in_progress', 'permission' => 'workshop.qc', 'hidden' => true],
                'release'       => ['label' => 'Release vehicle', 'from' => ['ready'], 'to' => 'released', 'permission' => 'workshop.release', 'hidden' => true],
                'cancel'        => ['label' => 'Cancel job', 'from' => ['booked', 'troubleshooting', 'estimating', 'awaiting_authorisation', 'authorised'], 'to' => 'cancelled', 'permission' => 'workshop.manage',
                                    'requires_note' => true, 'guard' => [\App\Services\Workshop\WorkshopService::class, 'cancelBlocker'], 'after' => [\App\Services\Workshop\WorkshopService::class, 'onCancelled']],
            ],
        ],

        // M009 credit notes: approved before they reduce what a customer owes (and before they go to eTIMS).
        'credit_note' => [
            'label'        => 'Credit note',
            'model'        => \App\Models\Invoice::class,
            'state_column' => 'status',
            'initial'      => 'draft',
            'route'        => 'invoices.show',
            'event'        => 'credit_note',
            'states' => [
                'draft'     => ['label' => 'Draft', 'tone' => ''],
                'pending'   => ['label' => 'Pending approval', 'tone' => 'warning'],
                'issued'    => ['label' => 'Issued', 'tone' => 'success'],
                'paid'      => ['label' => 'Fully used', 'tone' => 'success'],
                'cancelled' => ['label' => 'Cancelled', 'tone' => ''],
            ],
            'transitions' => [
                'submit'  => ['label' => 'Submit for approval', 'from' => ['draft'], 'to' => 'pending', 'permission' => 'invoices.credit_note',
                              'approval' => ['amount' => [\App\Services\Finance\InvoiceService::class, 'creditApprovalAmount'], 'levels' => 'finance.invoicing.credit_note_levels']],
                'approve' => ['label' => 'Approve credit note', 'from' => ['pending'], 'to' => 'issued', 'permission' => 'invoices.credit_approve', 'approves' => true, 'past' => 'approved',
                              'after' => [\App\Services\Finance\InvoiceService::class, 'onCreditApproved']],
                'reject'  => ['label' => 'Reject', 'from' => ['pending'], 'to' => 'cancelled', 'permission' => 'invoices.credit_approve', 'rejects' => true, 'requires_note' => true, 'past' => 'rejected'],
                'cancel'  => ['label' => 'Cancel', 'from' => ['draft'], 'to' => 'cancelled', 'permission' => 'invoices.credit_note', 'requires_note' => true],
            ],
        ],

        'employee_event' => [
            'label'        => 'HR event',
            'model'        => \App\Models\EmployeeEvent::class,
            'state_column' => 'status',
            'initial'      => 'draft',
            'route'        => 'hr.events.show',
            'event'        => 'employee_event',
            'states' => [
                'draft'     => ['label' => 'Draft', 'tone' => ''],
                'pending'   => ['label' => 'Pending approval', 'tone' => 'warning'],
                'approved'  => ['label' => 'Approved', 'tone' => 'success'],
                'rejected'  => ['label' => 'Returned', 'tone' => 'danger'],
                'cancelled' => ['label' => 'Cancelled', 'tone' => ''],
            ],
            'transitions' => [
                'submit'  => ['label' => 'Submit for approval', 'from' => ['draft', 'rejected'], 'to' => 'pending', 'permission' => 'hr.manage',
                              'guard' => [\App\Services\Hr\EmployeeService::class, 'submitBlocker'],
                              'approval' => ['amount' => 'amount', 'levels' => 'hr.event_approval_levels']],
                'approve' => ['label' => 'Approve', 'from' => ['pending'], 'to' => 'approved', 'permission' => 'hr.approve', 'approves' => true, 'past' => 'approved',
                              'after' => [\App\Services\Hr\EmployeeService::class, 'onEventApproved']],
                'reject'  => ['label' => 'Return', 'from' => ['pending'], 'to' => 'rejected', 'permission' => 'hr.approve', 'rejects' => true, 'requires_note' => true, 'past' => 'returned'],
                'cancel'  => ['label' => 'Cancel', 'from' => ['draft', 'pending', 'rejected', 'approved'], 'to' => 'cancelled', 'permission' => 'hr.manage', 'requires_note' => true,
                              'guard' => [\App\Services\Hr\EmployeeService::class, 'cancelBlocker']],
            ],
        ],

        'leave_request' => [
            'label'        => 'Leave request',
            'model'        => \App\Models\LeaveRequest::class,
            'state_column' => 'status',
            'initial'      => 'draft',
            'route'        => 'hr.leave.show',
            'event'        => 'leave_request',
            'states' => [
                'draft'     => ['label' => 'Draft', 'tone' => ''],
                'pending'   => ['label' => 'Awaiting approval', 'tone' => 'warning'],
                'approved'  => ['label' => 'Approved', 'tone' => 'success'],
                'rejected'  => ['label' => 'Declined', 'tone' => 'danger'],
                'cancelled' => ['label' => 'Cancelled', 'tone' => ''],
            ],
            'transitions' => [
                // Leave is decided by the employee's own supervisor (or HR), so the task is assigned to that person
                // in LeaveService::onSubmitted rather than broadcast to every holder of the permission.
                'submit'  => ['label' => 'Submit', 'from' => ['draft'], 'to' => 'pending', 'guard' => [\App\Services\Hr\LeaveService::class, 'submitBlocker'],
                              'after' => [\App\Services\Hr\LeaveService::class, 'onSubmitted']],
                'approve' => ['label' => 'Approve leave', 'from' => ['pending'], 'to' => 'approved', 'permission' => 'hr.leave.approve_team',
                              'guard' => [\App\Services\Hr\LeaveService::class, 'deciderBlocker'], 'after' => [\App\Services\Hr\LeaveService::class, 'onApproved']],
                'reject'  => ['label' => 'Decline', 'from' => ['pending'], 'to' => 'rejected', 'permission' => 'hr.leave.approve_team', 'requires_note' => true,
                              'guard' => [\App\Services\Hr\LeaveService::class, 'deciderBlocker'], 'after' => [\App\Services\Hr\LeaveService::class, 'onRejected']],
                'cancel'  => ['label' => 'Cancel leave', 'from' => ['draft', 'pending', 'approved'], 'to' => 'cancelled', 'requires_note' => true,
                              'guard' => [\App\Services\Hr\LeaveService::class, 'cancelBlocker'], 'after' => [\App\Services\Hr\LeaveService::class, 'onCancelled']],
            ],
        ],

        'payroll_run' => [
            'label'        => 'Payroll run',
            'model'        => \App\Models\PayrollRun::class,
            'state_column' => 'status',
            'initial'      => 'draft',
            'route'        => 'payroll.show',
            'event'        => 'payroll_run',
            'states' => [
                'draft'     => ['label' => 'Draft — inputs open', 'tone' => ''],
                'pending'   => ['label' => 'Pending approval', 'tone' => 'warning'],
                'approved'  => ['label' => 'Approved — locked', 'tone' => 'info'],
                'paid'      => ['label' => 'Paid', 'tone' => 'success'],
                'cancelled' => ['label' => 'Cancelled', 'tone' => ''],
            ],
            'transitions' => [
                'submit'  => ['label' => 'Submit for approval', 'from' => ['draft'], 'to' => 'pending', 'permission' => 'payroll.prepare',
                              'guard' => [\App\Services\Payroll\PayrollService::class, 'submitBlocker'],
                              'approval' => ['amount' => 'total_net', 'levels' => 'hr.payroll.approval_levels']],
                'approve' => ['label' => 'Approve payroll', 'from' => ['pending'], 'to' => 'approved', 'permission' => 'payroll.approve', 'approves' => true, 'past' => 'approved',
                              'after' => [\App\Services\Payroll\PayrollService::class, 'onApproved']],
                'reject'  => ['label' => 'Return to preparer', 'from' => ['pending'], 'to' => 'draft', 'permission' => 'payroll.approve', 'rejects' => true, 'requires_note' => true, 'past' => 'returned'],
                'reopen'  => ['label' => 'Reopen (unlock)', 'from' => ['approved'], 'to' => 'draft', 'permission' => 'payroll.approve', 'requires_note' => true,
                              'after' => [\App\Services\Payroll\PayrollService::class, 'onReopened']],
                'pay'     => ['label' => 'Mark paid', 'from' => ['approved'], 'to' => 'paid', 'permission' => 'payroll.pay', 'maker_checker' => true, 'hidden' => true,
                              'after' => [\App\Services\Payroll\PayrollService::class, 'onPaid']],
                'cancel'  => ['label' => 'Cancel run', 'from' => ['draft'], 'to' => 'cancelled', 'permission' => 'payroll.prepare', 'requires_note' => true],
            ],
        ],

        // M020 weekly marketing plan: approved before anything runs; closed with a results review.
        'marketing_plan' => [
            'label'        => 'Marketing plan',
            'model'        => \App\Models\MarketingPlan::class,
            'state_column' => 'status',
            'initial'      => 'draft',
            'route'        => 'marketing.show',
            'event'        => 'marketing_plan',
            'states' => [
                'draft'    => ['label' => 'Draft', 'tone' => ''],
                'pending'  => ['label' => 'Pending approval', 'tone' => 'warning'],
                'approved' => ['label' => 'Approved — running', 'tone' => 'success'],
                'closed'   => ['label' => 'Closed (reviewed)', 'tone' => ''],
            ],
            'transitions' => [
                'submit'  => ['label' => 'Submit for approval', 'from' => ['draft'], 'to' => 'pending', 'permission' => 'marketing.manage',
                              'guard' => [\App\Services\Crm\MarketingService::class, 'submitBlocker'],
                              'approval' => ['amount' => 'budget', 'levels' => 'crm.marketing.approval_levels']],
                'approve' => ['label' => 'Approve plan', 'from' => ['pending'], 'to' => 'approved', 'permission' => 'marketing.approve', 'approves' => true, 'past' => 'approved'],
                'reject'  => ['label' => 'Return', 'from' => ['pending'], 'to' => 'draft', 'permission' => 'marketing.approve', 'rejects' => true, 'requires_note' => true, 'past' => 'returned'],
                'reopen'  => ['label' => 'Back to draft (re-plan)', 'from' => ['approved'], 'to' => 'draft', 'permission' => 'marketing.manage', 'requires_note' => true],
                'close'   => ['label' => 'Close week with review', 'from' => ['approved'], 'to' => 'closed', 'permission' => 'marketing.manage', 'requires_note' => true,
                              'after' => [\App\Services\Crm\MarketingService::class, 'onClosed']],
            ],
        ],

    ],

];
