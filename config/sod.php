<?php

/*
 * NF-04 segregation of duties: permission pairs one person should not hold together.
 * Maker-checker in the code already stops someone approving their OWN record; these pairs flag users who could
 * create-and-approve, or move value and hide it, across the whole system. Shown on the access review page and when a
 * role is edited; 'high' conflicts need a reviewer's written justification to mark a user reviewed.
 */
return [
    'review_every_days' => 90,     // each active user's access is re-reviewed at least this often
    'dormant_days'      => 60,     // no login for this long → flagged

    'conflicts' => [
        ['suppliers.manage',        'suppliers.bank',           'high',   'Create a supplier and set its bank account'],
        ['suppliers.bank',          'purchase_orders.approve',  'high',   'Change supplier bank details and approve the orders paid to them'],
        ['purchase_orders.create',  'purchase_orders.approve',  'medium', 'Raise and approve purchase orders'],
        ['purchase_orders.approve', 'stock.receive',            'medium', 'Approve an order and receive the goods'],
        ['stock.adjust',            'stock.adjust_approve',     'medium', 'Prepare and approve stock adjustments'],
        ['stock.count',             'stock.count_approve',      'medium', 'Count stock and approve the variances'],
        ['stock.hold',              'stock.hold_release',       'low',    'Quarantine stock and approve its release / write-off'],
        ['invoices.issue',          'invoices.credit_approve',  'high',   'Invoice and approve credit notes against it'],
        ['payments.receive',        'payments.reverse',         'high',   'Receive cash and reverse receipts'],
        ['payments.receive',        'bank.reconcile',           'high',   'Receive cash and reconcile the bank'],
        ['pricing.manage',          'quotations.approve_high',  'medium', 'Set prices/floors and approve high-value quotes'],
        ['customers.credit_request','customers.credit_approve', 'medium', 'Request and approve customer credit'],
        ['payroll.prepare',         'payroll.approve',          'high',   'Prepare and approve payroll'],
        ['payroll.approve',         'payroll.pay',              'high',   'Approve and pay payroll'],
        ['hr.manage',               'payroll.approve',          'medium', 'Change employee pay data and approve payroll'],
        ['users.update',            'audit.export',             'low',    'Change users and export the audit trail'],
        ['roles.update',            'access.review',            'high',   'Change role permissions and sign off access reviews'],
        ['vehicles.agents',         'vehicles.commission_approve', 'medium', 'Manage agents and approve their commission'],
    ],
];
