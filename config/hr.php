<?php

/*
 | M019 HR · M021 Payroll · M050 Backups — lists and policy knobs.
 | Statutory rates are NOT here: they are effective-dated rows in statutory_tables (Payroll → Statutory tables),
 | so a change in law is a new row with a start date, and past payslips keep the rates they were calculated with.
 */
return [

    'employment_types' => ['permanent' => 'Permanent', 'contract' => 'Fixed-term contract', 'casual' => 'Casual', 'intern' => 'Intern', 'attachment' => 'Industrial attachment'],

    'statuses' => [
        'onboarding' => ['Onboarding', 'info'], 'probation' => ['On probation', 'warning'], 'active' => ['Active', 'success'],
        'suspended' => ['Suspended', 'danger'], 'on_notice' => ['Serving notice', 'warning'], 'exited' => ['Exited', ''],
    ],

    'probation_months' => 6,                      // Employment Act s.42: up to 6 months, extendable once by up to 6 with consent

    // Lifecycle events. Each goes draft → pending (approval) → applied on its effective date's record.
    'events' => [
        'confirmation'     => ['label' => 'Confirmation after probation', 'fields' => ['confirmed_on']],
        'probation_extend' => ['label' => 'Probation extension',          'fields' => ['probation_end']],
        'transfer'         => ['label' => 'Transfer',                      'fields' => ['branch_id', 'department_id', 'supervisor_id']],
        'promotion'        => ['label' => 'Promotion / re-grading',        'fields' => ['job_title', 'grade', 'basic_salary']],
        'salary_change'    => ['label' => 'Salary change',                 'fields' => ['basic_salary']],
        'contract_renewal' => ['label' => 'Contract renewal',              'fields' => ['contract_end', 'employment_type']],
        'suspension'       => ['label' => 'Suspension',                    'fields' => []],
        'reinstatement'    => ['label' => 'Reinstatement',                 'fields' => []],
        'notice'           => ['label' => 'Notice of termination',         'fields' => ['exit_date', 'exit_reason']],
        'exit'             => ['label' => 'Exit',                          'fields' => ['exit_date', 'exit_reason']],
    ],
    'event_fields' => ['confirmed_on' => 'date', 'probation_end' => 'date', 'contract_end' => 'date', 'exit_date' => 'date', 'basic_salary' => 'money',
                       'branch_id' => 'branch', 'department_id' => 'department', 'supervisor_id' => 'employee', 'job_title' => 'text', 'grade' => 'text',
                       'employment_type' => 'employment_type', 'exit_reason' => 'exit_reason'],
    'exit_reasons' => ['resignation' => 'Resignation', 'termination' => 'Termination', 'redundancy' => 'Redundancy', 'contract_end' => 'End of contract',
                       'retirement' => 'Retirement', 'dismissal' => 'Summary dismissal', 'death' => 'Death', 'mutual' => 'Mutual separation'],
    'event_approval_levels' => [
        ['label' => 'HR manager', 'permission' => 'hr.approve'],
    ],
    'offboarding_checklist' => ['Return of company property (laptop, phone, keys, tools)', 'System access revoked', 'Clearance from stores and finance',
                                'Final dues computed (leave days, notice, service pay)', 'Certificate of service issued (Employment Act s.51)'],

    'relationships' => ['spouse' => 'Spouse', 'parent' => 'Parent', 'child' => 'Child', 'sibling' => 'Sibling', 'relative' => 'Other relative', 'friend' => 'Friend', 'other' => 'Other'],

    'document_types' => [
        'contract' => 'Employment contract', 'offer' => 'Offer letter', 'id_copy' => 'National ID / passport copy', 'kra_pin' => 'KRA PIN certificate',
        'certificate' => 'Academic / professional certificate', 'licence' => 'Driving / trade licence', 'good_conduct' => 'Police clearance certificate',
        'medical' => 'Medical fitness certificate', 'disability' => 'Disability exemption certificate', 'appraisal' => 'Appraisal', 'warning' => 'Warning letter',
        'clearance' => 'Clearance form', 'service_cert' => 'Certificate of service', 'other' => 'Other',
    ],
    'confidential_documents' => ['medical', 'disability', 'warning', 'good_conduct', 'id_copy'],
    'document_reminder_days' => 30,

    'skill_levels' => [1 => 'Basic', 2 => 'Competent', 3 => 'Advanced', 4 => 'Expert / trainer'],

    'leave' => [
        'year_start_month' => 1,                  // leave year = calendar year
        'weekend' => [6, 7],                      // ISO days not counted as working days (Sat, Sun). Use [7] for a 6-day week.
        'notify_hr_on_submit' => true,
    ],

    'attendance' => [
        'statuses' => ['present' => 'Present', 'late' => 'Late', 'half_day' => 'Half day', 'absent' => 'Absent', 'leave' => 'On leave', 'sick' => 'Sick',
                       'off' => 'Off / rest day', 'holiday' => 'Public holiday'],
        'deduct_absent' => true,                  // unexcused absence reduces pay pro-rata
        'working_days_per_month' => 26,           // divisor for daily rate (basic ÷ 26) and hourly rate (÷ hours)
        'hours_per_day' => 8,
        'overtime_rate_normal' => 1.5,            // Regulation of Wages (General) Order: 1.5× on normal days
        'overtime_rate_rest' => 2.0,              // 2× on rest days and public holidays
    ],

    'payroll' => [
        'approval_levels' => [
            ['label' => 'Finance manager', 'permission' => 'payroll.approve'],
            ['label' => 'Director', 'permission' => 'payroll.approve', 'min_amount' => 5000000],
        ],
        'one_third_rule_blocks' => true,          // refuse submission while any payslip takes home < 1/3 of pay
        'payslip_password' => 'kra_pin',          // emailed payslip PDFs are protected with the employee's KRA PIN (upper case)
        'banks' => ['KCB', 'Equity', 'Co-operative', 'NCBA', 'Absa', 'Stanbic', 'Standard Chartered', 'I&M', 'DTB', 'Family Bank', 'Sidian', 'Other'],
    ],

    'backups' => [
        'path'              => env('BACKUP_PATH', storage_path('app/backups')),  // put this on a separate disk/mount
        'key'               => env('BACKUP_KEY'),                                 // base64 32 bytes — php artisan backup:key
        'mysqldump'         => env('BACKUP_MYSQLDUMP', 'mysqldump'),
        'mysql'             => env('BACKUP_MYSQL', 'mysql'),
        'tar'               => env('BACKUP_TAR', 'tar'),
        'files_path'        => base_path('files'),
        'restore_database'  => env('BACKUP_RESTORE_DB'),                          // scratch DB for automated tests (default: <db>_restore_test)
        'timeout'           => 3600,
    ],
];
