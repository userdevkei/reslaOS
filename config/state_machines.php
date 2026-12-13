<?php

/*
 * BR14: allowed status transitions for records whose status is changed by their own service, not the WorkflowEngine
 * (engine-run records — quotations, sales orders, service jobs, credit notes … — are already checked against
 * config/workflows.php). Enforced by App\Models\Concerns\GuardsStatus on every save; every change is audited.
 *
 *   'transitions' => [from => [allowed to, …]]   a from-state not listed, or listed with [], is final.
 * A self-transition (same status) is always allowed. Updates through the query builder bypass this on purpose
 * (bulk housekeeping) and must keep their own where('status', …) guard.
 */
return [
    App\Models\PurchaseOrder::class => [
        'label' => 'Purchase order',
        'transitions' => [
            'draft'              => ['submitted', 'approved', 'cancelled'],
            'submitted'          => ['approved', 'draft', 'cancelled'],
            'approved'           => ['partially_received', 'received', 'closed', 'cancelled'],
            'partially_received' => ['received', 'closed'],
            'received'           => ['partially_received', 'closed'],   // a reversed GRN re-opens the balance
            'closed'             => [],
            'cancelled'          => [],
        ],
    ],
    App\Models\StockDocument::class => [
        'label' => 'Stock document',
        'transitions' => [
            'draft'      => ['counting', 'submitted', 'dispatched', 'posted', 'cancelled'],
            'counting'   => ['submitted', 'posted', 'cancelled'],
            'submitted'  => ['posted', 'dispatched', 'draft', 'cancelled'],
            'dispatched' => ['received', 'short'],
            'short'      => [],
            'received'   => [],
            'posted'     => [],
            'cancelled'  => [],
        ],
    ],
    App\Models\OemOrder::class => [
        'label' => 'Isuzu order',
        'transitions' => [
            'preparing'         => ['submitted', 'cancelled'],
            'submitted'         => ['acknowledged', 'partially_shipped', 'shipped', 'closed', 'cancelled'],
            'acknowledged'      => ['partially_shipped', 'shipped', 'closed', 'cancelled'],
            'partially_shipped' => ['shipped', 'closed', 'cancelled'],
            'shipped'           => ['closed'],
            'closed'            => [],
            'cancelled'         => [],
        ],
    ],
    App\Models\PortalRequest::class => [
        'label' => 'Portal request',
        'transitions' => [
            'submitted' => ['in_review', 'quoted', 'closed', 'cancelled'],
            'in_review' => ['quoted', 'closed', 'cancelled'],
            'quoted'    => ['closed'],
            'closed'    => [],
            'cancelled' => [],
        ],
    ],
    App\Models\AgentCommission::class => [
        'label' => 'Agent commission',
        'transitions' => [
            'pending'   => ['approved', 'cancelled'],
            'approved'  => ['paid', 'cancelled'],
            'paid'      => [],
            'cancelled' => [],
        ],
    ],
    App\Models\MarketingActivity::class => [
        'label' => 'Marketing activity',
        'transitions' => [
            'planned'   => ['sending', 'done', 'cancelled'],
            'sending'   => ['done', 'cancelled'],
            'done'      => [],
            'cancelled' => [],
        ],
    ],
    App\Models\StockHold::class => [
        'label' => 'Stock hold',
        'transitions' => [
            'held'             => ['release_requested', 'written_off'],
            'release_requested' => ['released', 'held', 'written_off'],
            'released'         => [],
            'written_off'      => [],
        ],
    ],
];
