<?php

/*
| Role-based dashboard (Owner command centre, KPI Handbook §3–4).
| A tile is shown only to users holding its permission, so each role sees its own slice; the owner/administrator sees all.
| Every KPI carries definition, formula, source, owner, target, alert threshold, refresh and drill-down (Handbook §4).
| Targets and alert thresholds below are defaults; the owner changes them under Dashboard → KPI targets.
|   unit: money | count | pct | hours
|   alert: ['>', n] or ['<', n] — tile turns red when the value crosses n; amber within 10 % of it.
*/
return [
    'cache_minutes' => 5,

    'areas' => [
        'sales'    => ['label' => 'Sales',    'icon' => 'trending-up', 'question' => 'Which enquiries are unassigned or overdue? Why are quotes not converting?'],
        'profit'   => ['label' => 'Profit',   'icon' => 'banknote',    'question' => 'Which products, customers or branches are unprofitable?'],
        'cash'     => ['label' => 'Cash',     'icon' => 'credit-card', 'question' => 'What cash is confirmed, what is merely invoiced, and what falls due?'],
        'stock'    => ['label' => 'Stock',    'icon' => 'box',     'question' => 'What should we transfer, source, buy or stop buying?'],
        'sourcing' => ['label' => 'Sourcing', 'icon' => 'truck',       'question' => 'Which supplier delay threatens the customer promise?'],
        'delivery' => ['label' => 'Delivery', 'icon' => 'shield',      'question' => 'Who owns each late delivery and custody exception?'],
        'workshop' => ['label' => 'Workshop', 'icon' => 'wrench',      'question' => 'What is blocking release and where is rework occurring?'],
        'people'   => ['label' => 'People',   'icon' => 'users',       'question' => 'Who needs training, coaching or workload support?'],
        'customer' => ['label' => 'Customer', 'icon' => 'message',     'question' => 'Which customer needs a response or recovery action?'],
        'system'   => ['label' => 'System',   'icon' => 'sliders',    'question' => 'Can we trust the data and recover if a system fails?'],
    ],

    'kpis' => [
        // ---- Sales
        'sales.leads_open' => ['area' => 'sales', 'label' => 'Open enquiries', 'unit' => 'count', 'permission' => 'leads.view', 'owner' => 'Sales manager',
            'definition' => 'Leads not yet won or lost.', 'formula' => 'COUNT(leads) WHERE stage NOT IN (won, lost)', 'source' => 'leads', 'drill' => ['leads.index']],
        'sales.leads_stale' => ['area' => 'sales', 'label' => 'Unassigned or overdue enquiries', 'unit' => 'count', 'permission' => 'leads.view', 'owner' => 'Sales manager', 'alert' => ['>', 0],
            'definition' => 'Open leads with no owner, or whose next action date has passed.', 'formula' => 'COUNT(open leads) WHERE owner IS NULL OR next_action_at < now', 'source' => 'leads', 'drill' => ['leads.index']],
        'sales.quotes_open' => ['area' => 'sales', 'label' => 'Open quotations', 'unit' => 'money', 'permission' => 'quotations.view', 'owner' => 'Sales manager',
            'definition' => 'Value (incl. VAT) of approved, sent or partly accepted quotations still valid.', 'formula' => 'SUM(total) WHERE status IN (approved, sent, partially_accepted) AND valid_until ≥ today', 'source' => 'quotations', 'drill' => ['quotations.index']],
        'sales.quote_conversion' => ['area' => 'sales', 'label' => 'Quote conversion (30 days)', 'unit' => 'pct', 'permission' => 'quotations.view', 'owner' => 'Sales manager', 'target' => 40, 'alert' => ['<', 25],
            'definition' => 'Share of quotations sent in the last 30 days that the customer accepted wholly or partly.', 'formula' => 'accepted ÷ sent × 100, quote_date in last 30 days', 'source' => 'quotations', 'drill' => ['insights.sales']],
        'sales.orders_today' => ['area' => 'sales', 'label' => 'Orders confirmed today', 'unit' => 'money', 'permission' => 'orders.view', 'owner' => 'Sales manager',
            'definition' => 'Value (incl. VAT) of sales orders confirmed today, counter sales included.', 'formula' => 'SUM(total) WHERE confirmed_at = today', 'source' => 'sales_orders', 'drill' => ['orders.index']],
        'sales.lost_30d' => ['area' => 'sales', 'label' => 'Lost sales (30 days)', 'unit' => 'money', 'permission' => 'lost_sales.view', 'owner' => 'Sales manager', 'alert' => ['>', 500000],
            'definition' => 'Estimated value of demand we could not serve (no stock, price, lead time…).', 'formula' => 'SUM(estimated_value) WHERE occurred_at in last 30 days', 'source' => 'lost_sales', 'drill' => ['lost-sales.index']],
        'sales.vehicle_deals' => ['area' => 'sales', 'label' => 'Vehicle deals in progress', 'unit' => 'count', 'permission' => 'vehicles.view', 'owner' => 'Vehicle sales manager',
            'definition' => 'New-vehicle deals not yet handed over or lost.', 'formula' => 'COUNT(vehicle_deals) WHERE stage NOT IN (handed_over, lost)', 'source' => 'vehicle_deals', 'drill' => ['vehicles.index']],

        // ---- Profit
        'profit.revenue_mtd' => ['area' => 'profit', 'label' => 'Revenue month to date', 'unit' => 'money', 'permission' => 'insights.sales', 'owner' => 'Finance manager',
            'definition' => 'Invoiced value excluding VAT, net of credit notes, this month.', 'formula' => 'SUM(invoice line totals) − SUM(credit note line totals), invoice_date in month', 'source' => 'invoices, invoice_lines', 'drill' => ['insights.sales']],
        'profit.margin_mtd' => ['area' => 'profit', 'label' => 'Gross margin month to date', 'unit' => 'pct', 'permission' => 'insights.sales', 'owner' => 'Finance manager', 'target' => 25, 'alert' => ['<', 18],
            'definition' => 'Revenue less the cost of goods that left stock (sales and workshop), as a share of revenue.', 'formula' => '(revenue − Σ stock move value of sale/workshop issues) ÷ revenue × 100', 'source' => 'invoices, stock_moves', 'drill' => ['insights.sales']],
        'profit.discount_mtd' => ['area' => 'profit', 'label' => 'Discounts given month to date', 'unit' => 'money', 'permission' => 'insights.sales', 'owner' => 'Finance manager',
            'definition' => 'Discount on confirmed sales orders this month.', 'formula' => 'SUM(discount_total) WHERE confirmed_at in month', 'source' => 'sales_orders', 'drill' => ['orders.index']],
        'profit.below_floor_30d' => ['area' => 'profit', 'label' => 'Quotes below floor price (30 days)', 'unit' => 'count', 'permission' => 'insights.sales', 'owner' => 'Finance manager', 'alert' => ['>', 5],
            'definition' => 'Quotations priced below a floor (needed approval).', 'formula' => 'COUNT(quotations) WHERE below_floor AND quote_date in last 30 days', 'source' => 'quotations', 'drill' => ['quotations.index']],

        // ---- Cash
        'cash.received_today' => ['area' => 'cash', 'label' => 'Received today', 'unit' => 'money', 'permission' => 'insights.cash', 'owner' => 'Finance manager',
            'definition' => 'Posted receipts dated today, all methods.', 'formula' => 'SUM(payments.amount) WHERE status = posted AND received_on = today', 'source' => 'payments', 'drill' => ['insights.cash']],
        'cash.receivable' => ['area' => 'cash', 'label' => 'Receivables', 'unit' => 'money', 'permission' => 'collections.view', 'owner' => 'Credit controller',
            'definition' => 'Unpaid balance of issued invoices.', 'formula' => 'SUM(invoices.balance) WHERE open', 'source' => 'invoices', 'drill' => ['collections.aging']],
        'cash.overdue_pct' => ['area' => 'cash', 'label' => 'Overdue share of receivables', 'unit' => 'pct', 'permission' => 'collections.view', 'owner' => 'Credit controller', 'target' => 10, 'alert' => ['>', 25],
            'definition' => 'Part of receivables past the due date.', 'formula' => 'SUM(balance WHERE due_date < today) ÷ SUM(balance) × 100', 'source' => 'invoices', 'drill' => ['collections.aging']],
        'cash.unreconciled' => ['area' => 'cash', 'label' => 'Statement lines unmatched', 'unit' => 'count', 'permission' => 'bank.view', 'owner' => 'Finance manager', 'alert' => ['>', 20],
            'definition' => 'Imported bank / M-Pesa statement lines not matched to a receipt or cleared.', 'formula' => 'COUNT(bank_lines) WHERE status = unmatched', 'source' => 'bank_lines', 'drill' => ['bank.index']],
        'cash.mpesa_unreceipted' => ['area' => 'cash', 'label' => 'M-Pesa not receipted', 'unit' => 'count', 'permission' => 'payments.view', 'owner' => 'Cashier', 'alert' => ['>', 0],
            'definition' => 'Completed M-Pesa payments with no receipt yet.', 'formula' => 'COUNT(mpesa_transactions completed) WITHOUT payment', 'source' => 'mpesa_transactions, payments', 'drill' => ['payments.mpesa']],
        'cash.on_account' => ['area' => 'cash', 'label' => 'Money on account (unallocated)', 'unit' => 'money', 'permission' => 'payments.view', 'owner' => 'Credit controller',
            'definition' => 'Received but not yet set against an invoice.', 'formula' => 'SUM(payments.unallocated) WHERE status = posted', 'source' => 'payments', 'drill' => ['payments.index']],

        // ---- Stock
        'stock.stockouts' => ['area' => 'stock', 'label' => 'Stocked items at zero', 'unit' => 'count', 'permission' => 'stock.view', 'owner' => 'Stores manager', 'alert' => ['>', 10],
            'definition' => 'Active stock items with a reorder level whose available quantity is zero or less.', 'formula' => 'COUNT(products) WHERE reorder_level > 0 AND Σ available ≤ 0', 'source' => 'products, stock_balances', 'drill' => ['stock.index']],
        'stock.below_reorder' => ['area' => 'stock', 'label' => 'Below reorder level', 'unit' => 'count', 'permission' => 'stock.view', 'owner' => 'Stores manager',
            'definition' => 'Active stock items whose available quantity is under the reorder level.', 'formula' => 'COUNT(products) WHERE Σ available < reorder_level', 'source' => 'products, stock_balances', 'drill' => ['stock.index']],
        'stock.quarantine' => ['area' => 'stock', 'label' => 'Lines in quarantine / damaged', 'unit' => 'count', 'permission' => 'stock.view', 'owner' => 'Stores manager', 'alert' => ['>', 0],
            'definition' => 'Stock balances held in quarantine or damaged state, awaiting a decision.', 'formula' => 'COUNT(stock_balances) WHERE state IN (quarantine, damaged) AND quantity > 0', 'source' => 'stock_balances', 'drill' => ['stock.index']],
        'stock.dead_value' => ['area' => 'stock', 'label' => 'Dead stock value (180 days)', 'unit' => 'money', 'permission' => 'stock.view', 'owner' => 'Stores manager', 'alert' => ['>', 1000000],
            'definition' => 'Value of items on hand with no issue and no receipt in 180 days.', 'formula' => 'SUM(product_costs.value) WHERE quantity > 0 AND last movement < today − 180', 'source' => 'product_costs', 'drill' => ['stock.index']],
        'stock.value' => ['area' => 'stock', 'label' => 'Stock value', 'unit' => 'money', 'permission' => 'stock.view', 'owner' => 'Finance manager',
            'definition' => 'Owned stock at weighted average cost.', 'formula' => 'SUM(product_costs.value)', 'source' => 'product_costs', 'drill' => ['stock.index']],

        // ---- Sourcing
        'sourcing.po_pending' => ['area' => 'sourcing', 'label' => 'LPOs awaiting approval', 'unit' => 'count', 'permission' => 'purchase_orders.view', 'owner' => 'Procurement manager', 'alert' => ['>', 0],
            'definition' => 'Purchase orders submitted and not yet approved.', 'formula' => 'COUNT(purchase_orders) WHERE status = submitted', 'source' => 'purchase_orders', 'drill' => ['purchase-orders.index']],
        'sourcing.po_late' => ['area' => 'sourcing', 'label' => 'LPOs past expected date', 'unit' => 'count', 'permission' => 'purchase_orders.view', 'owner' => 'Procurement manager', 'alert' => ['>', 0],
            'definition' => 'Approved purchase orders not fully received by their expected date.', 'formula' => 'COUNT(purchase_orders) WHERE status IN (approved, partially_received) AND expected_date < today', 'source' => 'purchase_orders', 'drill' => ['purchase-orders.index']],
        'sourcing.commitments' => ['area' => 'sourcing', 'label' => 'Open purchase commitments', 'unit' => 'money', 'permission' => 'purchase_orders.view', 'owner' => 'Finance manager',
            'definition' => 'Value (KES) of approved purchase orders still to be received.', 'formula' => 'SUM(total_base) WHERE status IN (approved, partially_received)', 'source' => 'purchase_orders', 'drill' => ['purchase-orders.index']],
        'sourcing.rfqs_open' => ['area' => 'sourcing', 'label' => 'Partner RFQs open', 'unit' => 'count', 'permission' => 'partners.view', 'owner' => 'Procurement manager',
            'definition' => 'Requests for quotation to the dealer network still open.', 'formula' => 'COUNT(partner_rfqs) WHERE status = open', 'source' => 'partner_rfqs', 'drill' => ['partners.index']],
        'sourcing.oem_late' => ['area' => 'sourcing', 'label' => 'OEM orders past ETA', 'unit' => 'count', 'permission' => 'oem_orders.view', 'owner' => 'Procurement manager', 'alert' => ['>', 0],
            'definition' => 'Isuzu/OEM orders whose ETA has passed without receipt.', 'formula' => 'COUNT(oem_orders) WHERE eta < today AND status NOT IN (received, cancelled)', 'source' => 'oem_orders', 'drill' => ['oem.index']],

        // ---- Delivery
        'delivery.awaiting' => ['area' => 'delivery', 'label' => 'Orders awaiting delivery', 'unit' => 'count', 'permission' => 'orders.view', 'owner' => 'Dispatch lead',
            'definition' => 'Confirmed orders not fully delivered.', 'formula' => 'COUNT(sales_orders) WHERE status = confirmed AND fulfilment ≠ delivered', 'source' => 'sales_orders', 'drill' => ['orders.index']],
        'delivery.late' => ['area' => 'delivery', 'label' => 'Late against required date', 'unit' => 'count', 'permission' => 'orders.view', 'owner' => 'Dispatch lead', 'alert' => ['>', 0],
            'definition' => 'Confirmed orders not fully delivered whose required date has passed.', 'formula' => 'COUNT(awaiting delivery) WHERE required_date < today', 'source' => 'sales_orders', 'drill' => ['orders.index']],
        'delivery.custody_exceptions' => ['area' => 'delivery', 'label' => 'Gate exits without a pass (7 days)', 'unit' => 'count', 'permission' => 'gate.view', 'owner' => 'Security lead', 'alert' => ['>', 0],
            'definition' => 'Exits recorded under override, with no gate pass.', 'formula' => 'COUNT(gate_movements) WHERE override AND occurred_at in last 7 days', 'source' => 'gate_movements', 'drill' => ['gate.index', ['show' => 'today']]],
        'delivery.on_site' => ['area' => 'delivery', 'label' => 'Vehicles on site', 'unit' => 'count', 'permission' => 'gate.view', 'owner' => 'Security lead',
            'definition' => 'Vehicles whose last gate crossing was in.', 'formula' => 'COUNT(registrations) WHERE last gate_movement.direction = in', 'source' => 'gate_movements', 'drill' => ['gate.index']],

        // ---- Workshop
        'workshop.wip' => ['area' => 'workshop', 'label' => 'Jobs on the floor', 'unit' => 'count', 'permission' => 'workshop.view', 'owner' => 'Workshop controller',
            'definition' => 'Jobs in progress, on hold or in quality check.', 'formula' => 'COUNT(service_jobs) WHERE status IN (in_progress, on_hold, quality_check)', 'source' => 'service_jobs', 'drill' => ['workshop.jobs.index']],
        'workshop.utilisation' => ['area' => 'workshop', 'label' => 'Bay utilisation now', 'unit' => 'pct', 'permission' => 'workshop.view', 'owner' => 'Workshop controller', 'target' => 80, 'alert' => ['<', 50],
            'definition' => 'Active bays holding a job right now.', 'formula' => 'bays with a job on the floor ÷ active bays × 100', 'source' => 'workshop_bays, service_jobs', 'drill' => ['workshop.jobs.index']],
        'workshop.blocked' => ['area' => 'workshop', 'label' => 'Waiting on customer or parts', 'unit' => 'count', 'permission' => 'workshop.view', 'owner' => 'Service advisor', 'alert' => ['>', 5],
            'definition' => 'Jobs awaiting customer authorisation, plus jobs on hold.', 'formula' => 'COUNT(service_jobs) WHERE status IN (awaiting_authorisation, on_hold)', 'source' => 'service_jobs', 'drill' => ['workshop.jobs.index']],
        'workshop.ready' => ['area' => 'workshop', 'label' => 'Ready, not collected', 'unit' => 'count', 'permission' => 'workshop.view', 'owner' => 'Service advisor', 'alert' => ['>', 3],
            'definition' => 'Jobs that passed quality check and have not been released.', 'formula' => 'COUNT(service_jobs) WHERE status = ready', 'source' => 'service_jobs', 'drill' => ['workshop.jobs.index']],
        'workshop.late' => ['area' => 'workshop', 'label' => 'Past promised time', 'unit' => 'count', 'permission' => 'workshop.view', 'owner' => 'Workshop controller', 'alert' => ['>', 0],
            'definition' => 'Open jobs not yet ready whose promised time has passed.', 'formula' => 'COUNT(service_jobs) WHERE promised_at < now AND status before ready', 'source' => 'service_jobs', 'drill' => ['workshop.jobs.index']],
        'workshop.qc_fail' => ['area' => 'workshop', 'label' => 'QC failure rate (30 days)', 'unit' => 'pct', 'permission' => 'workshop.view', 'owner' => 'Workshop controller', 'target' => 5, 'alert' => ['>', 10],
            'definition' => 'Quality checks failed — work sent back for rework.', 'formula' => 'failed QC ÷ all QC × 100, last 30 days', 'source' => 'service_job_inspections', 'drill' => ['workshop.jobs.index']],
        'workshop.efficiency' => ['area' => 'workshop', 'label' => 'Labour efficiency (30 days)', 'unit' => 'pct', 'permission' => 'workshop.view', 'owner' => 'Workshop controller', 'target' => 100, 'alert' => ['<', 75],
            'definition' => 'Hours sold on released jobs against hours technicians clocked on them.', 'formula' => 'Σ authorised labour hours ÷ Σ clocked hours × 100, jobs released in last 30 days', 'source' => 'service_job_lines, service_job_time_logs', 'drill' => ['workshop.jobs.index']],

        // ---- People
        'people.headcount' => ['area' => 'people', 'label' => 'Active staff', 'unit' => 'count', 'permission' => 'hr.view', 'owner' => 'HR officer',
            'definition' => 'Employees with status active.', 'formula' => 'COUNT(employees) WHERE status = active', 'source' => 'employees', 'drill' => ['hr.employees.index']],
        'people.on_leave' => ['area' => 'people', 'label' => 'On leave today', 'unit' => 'count', 'permission' => 'hr.view', 'owner' => 'HR officer',
            'definition' => 'Approved leave covering today.', 'formula' => 'COUNT(leave_requests) WHERE status = approved AND today BETWEEN start_date AND end_date', 'source' => 'leave_requests', 'drill' => ['hr.leave.index']],
        'people.absent' => ['area' => 'people', 'label' => 'Absent today', 'unit' => 'count', 'permission' => 'hr.view', 'owner' => 'Line manager', 'alert' => ['>', 2],
            'definition' => 'Attendance records marked absent today.', 'formula' => 'COUNT(attendance_records) WHERE date = today AND status = absent', 'source' => 'attendance_records', 'drill' => ['hr.attendance.index']],
        'people.leave_pending' => ['area' => 'people', 'label' => 'Leave requests to decide', 'unit' => 'count', 'permission' => 'hr.leave.approve_team', 'owner' => 'Line manager', 'alert' => ['>', 0],
            'definition' => 'Leave requests submitted and not yet approved or rejected.', 'formula' => 'COUNT(leave_requests) WHERE status = pending', 'source' => 'leave_requests', 'drill' => ['hr.leave.index']],
        'people.docs_expiring' => ['area' => 'people', 'label' => 'Credentials expiring (30 days)', 'unit' => 'count', 'permission' => 'hr.view', 'owner' => 'HR officer', 'alert' => ['>', 0],
            'definition' => 'Staff documents (licences, certificates, permits) expiring within 30 days or already expired.', 'formula' => 'COUNT(employee_documents) WHERE expires_on ≤ today + 30', 'source' => 'employee_documents', 'drill' => ['hr.employees.index']],
        'people.probation' => ['area' => 'people', 'label' => 'Probation ending (30 days)', 'unit' => 'count', 'permission' => 'hr.view', 'owner' => 'HR officer',
            'definition' => 'Active staff whose probation ends within 30 days and are not yet confirmed.', 'formula' => 'COUNT(employees) WHERE probation_end ≤ today + 30 AND confirmed_on IS NULL', 'source' => 'employees', 'drill' => ['hr.employees.index']],

        // ---- Customer
        'customer.unread' => ['area' => 'customer', 'label' => 'Unread conversations', 'unit' => 'count', 'permission' => 'conversations.view', 'owner' => 'Customer service lead', 'alert' => ['>', 0],
            'definition' => 'Customer threads with unread inbound messages.', 'formula' => 'COUNT(conversations) WHERE unread > 0', 'source' => 'conversations', 'drill' => ['conversations.index']],
        'customer.waiting' => ['area' => 'customer', 'label' => 'Waiting over 2 hours', 'unit' => 'count', 'permission' => 'conversations.view', 'owner' => 'Customer service lead', 'alert' => ['>', 0],
            'definition' => 'Unread threads whose last customer message is more than 2 hours old (response SLA).', 'formula' => 'COUNT(conversations) WHERE unread > 0 AND last_inbound_at < now − 2 h', 'source' => 'conversations', 'drill' => ['conversations.index']],
        'customer.credit_requests' => ['area' => 'customer', 'label' => 'Credit requests pending', 'unit' => 'count', 'permission' => 'customers.view', 'owner' => 'Credit controller', 'alert' => ['>', 0],
            'definition' => 'Customer credit limit / terms requests awaiting a decision.', 'formula' => 'COUNT(customer_credit_requests) WHERE status = pending', 'source' => 'customer_credit_requests', 'drill' => ['customers.index']],
        'customer.promises_broken' => ['area' => 'customer', 'label' => 'Broken promises to pay', 'unit' => 'count', 'permission' => 'collections.view', 'owner' => 'Credit controller', 'alert' => ['>', 0],
            'definition' => 'Open promises to pay whose date has passed.', 'formula' => 'COUNT(collection_notes) WHERE promise_status = open AND promise_date < today', 'source' => 'collection_notes', 'drill' => ['collections.aging']],

        // ---- System
        'system.backup_age' => ['area' => 'system', 'label' => 'Hours since last good backup', 'unit' => 'hours', 'permission' => 'backups.view', 'owner' => 'System administrator', 'alert' => ['>', 26],
            'definition' => 'Age of the newest successful backup (recovery point).', 'formula' => 'now − MAX(finished_at) WHERE status = succeeded', 'source' => 'backup_runs', 'drill' => ['backups.index']],
        'system.integration_errors' => ['area' => 'system', 'label' => 'Integration failures (24 h)', 'unit' => 'count', 'permission' => 'integrations.view', 'owner' => 'System administrator', 'alert' => ['>', 5],
            'definition' => 'Failed calls to M-Pesa, eTIMS, email/SMS/WhatsApp gateways.', 'formula' => 'COUNT(integration_logs) WHERE status = failed AND created_at in last 24 h', 'source' => 'integration_logs', 'drill' => ['integrations.index']],
        'system.outbox_backlog' => ['area' => 'system', 'label' => 'Event backlog', 'unit' => 'count', 'permission' => 'integrations.view', 'owner' => 'System administrator', 'alert' => ['>', 50],
            'definition' => 'Outbound events retrying or dead-lettered, or pending over 15 minutes.', 'formula' => 'COUNT(outbox_events) WHERE status IN (failed, dead) OR (pending AND created_at < now − 15 min)', 'source' => 'outbox_events', 'drill' => ['integrations.index']],
        'system.etims_unsigned' => ['area' => 'system', 'label' => 'Invoices not signed by eTIMS', 'unit' => 'count', 'permission' => 'invoices.view', 'owner' => 'Finance manager', 'alert' => ['>', 0],
            'definition' => 'Issued invoices / credit notes without a KRA signature (manual, pending or failed).', 'formula' => "COUNT(invoices) WHERE etims_status IN (manual, pending, failed) AND status ≠ cancelled", 'source' => 'invoices', 'drill' => ['invoices.index']],
    ],
];
