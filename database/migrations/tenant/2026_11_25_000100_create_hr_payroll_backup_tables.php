<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Patch 5 — people and resilience.
 *
 *  M019 departments · employees · employee_contacts · employee_events · employee_documents · skills · employee_skills
 *       leave_types · leave_ledger · leave_requests · public_holidays · attendance_records · employee_change_requests
 *  M021 statutory_tables · pay_items · employee_pay_items · payroll_runs · payroll_inputs · payslips · payslip_lines
 *  M050 backup_runs · restore_tests · backup_incidents
 */
return new class extends Migration {
    public function up(): void
    {
        /* ====================== M019 HR ====================== */

        Schema::create('departments', function (Blueprint $table) {
            $table->sid();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->sidRef('parent_id')->nullable();
            $table->sidRef('head_employee_id')->nullable();
            $table->string('cost_centre', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 20)->unique();                     // EMP-0001 (payroll number)
            $table->sidRef('user_id')->nullable()->unique();             // one login per employee
            $table->string('first_name', 60);
            $table->string('middle_name', 60)->nullable();
            $table->string('last_name', 60);
            $table->string('sex', 10)->nullable();                       // male | female (statutory returns)
            $table->date('date_of_birth')->nullable();
            $table->text('national_id')->nullable();                     // encrypted at rest
            $table->string('kra_pin', 15)->nullable()->unique();
            $table->string('nssf_no', 20)->nullable();
            $table->string('shif_no', 20)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('personal_email', 150)->nullable();
            $table->string('work_email', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->sidRef('branch_id')->nullable()->index();
            $table->sidRef('department_id')->nullable()->index();
            $table->string('job_title', 120)->nullable();
            $table->string('grade', 30)->nullable();
            $table->sidRef('supervisor_id')->nullable()->index();        // employees.id
            $table->string('employment_type', 15)->default('permanent'); // permanent | contract | casual | intern | attachment
            $table->date('hire_date');
            $table->date('probation_end')->nullable();
            $table->date('confirmed_on')->nullable();
            $table->date('contract_end')->nullable();
            $table->string('status', 12)->default('active')->index();    // onboarding | probation | active | suspended | on_notice | exited
            $table->date('exit_date')->nullable();
            $table->string('exit_reason', 30)->nullable();
            // Pay
            $table->boolean('on_payroll')->default(true);
            $table->decimal('basic_salary', 18, 2)->default(0);
            $table->string('payment_method', 10)->default('bank');      // bank | mpesa | cash
            $table->string('bank_name', 80)->nullable();
            $table->string('bank_branch', 80)->nullable();
            $table->string('bank_code', 15)->nullable();
            $table->text('account_no')->nullable();                      // encrypted at rest
            $table->string('account_name', 120)->nullable();
            $table->string('mpesa_phone', 20)->nullable();
            $table->boolean('is_resident')->default(true);
            $table->boolean('disability_exempt')->default(false);        // KRA exemption certificate on file
            $table->date('disability_cert_expiry')->nullable();
            $table->boolean('nssf_exempt')->default(false);
            $table->boolean('nssf_tier2_contracted_out')->default(false);
            $table->sidRef('photo_file_id')->nullable();
            $table->text('notes')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['last_name', 'first_name']);
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('department_id')->references('id')->on('departments')->nullOnDelete();
            $table->foreign('supervisor_id')->references('id')->on('employees')->nullOnDelete();
        });

        Schema::create('employee_contacts', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('employee_id')->index();
            $table->string('name', 150);
            $table->string('relationship', 30);
            $table->string('phone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->boolean('is_emergency')->default(true);
            $table->boolean('is_beneficiary')->default(false);
            $table->decimal('benefit_share', 5, 2)->nullable();         // % of benefits
            $table->timestamps();
            $table->foreign('employee_id')->references('id')->on('employees')->cascadeOnDelete();
        });

        Schema::create('employee_events', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();
            $table->sidRef('employee_id')->index();
            $table->string('type', 20);                                  // see config hr.events
            $table->date('effective_date');
            $table->json('changes')->nullable();                         // {field: [from, to]}
            $table->decimal('amount', 18, 2)->nullable();                // new basic salary (approval limit basis)
            $table->text('reason')->nullable();
            $table->string('status', 12)->default('draft')->index();     // draft | pending | applied | rejected | cancelled
            $table->sidRef('evidence_file_id')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
            $table->foreign('employee_id')->references('id')->on('employees')->cascadeOnDelete();
        });

        Schema::create('employee_change_requests', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('employee_id')->index();
            $table->string('kind', 20);                                  // bank_details
            $table->text('payload');                                     // encrypted JSON of the new values
            $table->string('status', 10)->default('pending')->index();   // pending | approved | rejected
            $table->sidRef('requested_by');
            $table->sidRef('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->foreign('employee_id')->references('id')->on('employees')->cascadeOnDelete();
        });

        Schema::create('employee_documents', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('employee_id')->index();
            $table->string('type', 30);                                  // config hr.document_types
            $table->string('title', 150);
            $table->string('reference', 60)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable()->index();
            $table->sidRef('evidence_file_id')->nullable();
            $table->boolean('is_confidential')->default(false);
            $table->sidRef('created_by')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->foreign('employee_id')->references('id')->on('employees')->cascadeOnDelete();
        });

        Schema::create('skills', function (Blueprint $table) {
            $table->sid();
            $table->string('name', 120)->unique();
            $table->string('category', 40)->nullable();                  // technical | licence | certification | language | soft
            $table->boolean('requires_certificate')->default(false);
            $table->timestamps();
        });

        Schema::create('employee_skills', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('employee_id');
            $table->sidRef('skill_id');
            $table->unsignedTinyInteger('level')->default(2);            // 1 basic … 4 expert
            $table->string('certificate_no', 60)->nullable();
            $table->date('certified_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->sidRef('evidence_file_id')->nullable();
            $table->sidRef('verified_by')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'skill_id']);
            $table->foreign('employee_id')->references('id')->on('employees')->cascadeOnDelete();
            $table->foreign('skill_id')->references('id')->on('skills')->restrictOnDelete();
        });

        Schema::create('leave_types', function (Blueprint $table) {
            $table->sid();
            $table->string('code', 20)->unique();
            $table->string('name', 80);
            $table->decimal('days_per_year', 6, 2)->default(0);
            $table->string('accrual', 10)->default('monthly');          // monthly | annual | none (granted per request)
            $table->boolean('working_days')->default(true);              // false = calendar days (maternity, paternity)
            $table->decimal('pay_rate', 4, 2)->default(1);               // 1 full pay, 0.5 half pay, 0 unpaid
            $table->decimal('carry_forward_max', 6, 2)->default(0);
            $table->unsignedSmallInteger('max_per_request')->nullable();
            $table->unsignedSmallInteger('min_service_months')->default(0);
            $table->string('sex', 10)->nullable();                       // restricts eligibility
            $table->boolean('requires_document')->default(false);
            $table->boolean('allow_negative')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();
            $table->sidRef('employee_id')->index();
            $table->sidRef('leave_type_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('half_day')->default(false);
            $table->decimal('days', 6, 2);
            $table->text('reason')->nullable();
            $table->sidRef('reliever_id')->nullable();                   // employees.id
            $table->string('contact_while_away', 60)->nullable();
            $table->sidRef('evidence_file_id')->nullable();
            $table->string('status', 12)->default('draft')->index();     // draft | pending | approved | rejected | cancelled
            $table->sidRef('branch_id')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
            $table->index(['start_date', 'end_date']);
            $table->foreign('employee_id')->references('id')->on('employees')->cascadeOnDelete();
            $table->foreign('leave_type_id')->references('id')->on('leave_types')->restrictOnDelete();
        });

        // Balance = SUM(days) per employee + type + leave year. Entries are never edited; corrections are new entries.
        Schema::create('leave_ledger', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('employee_id');
            $table->sidRef('leave_type_id');
            $table->unsignedSmallInteger('year');
            $table->string('kind', 12);                                  // accrual | grant | taken | reversal | adjustment | carry | expiry
            $table->decimal('days', 7, 2);                               // + adds to balance, − uses it
            $table->date('entry_date');
            $table->string('period', 7)->nullable();                     // YYYY-MM for accruals (idempotency)
            $table->sidRef('leave_request_id')->nullable();
            $table->string('note', 255)->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->index(['employee_id', 'leave_type_id', 'year']);
            $table->unique(['employee_id', 'leave_type_id', 'kind', 'period'], 'leave_ledger_accrual_once');
            $table->foreign('employee_id')->references('id')->on('employees')->cascadeOnDelete();
            $table->foreign('leave_type_id')->references('id')->on('leave_types')->restrictOnDelete();
        });

        Schema::create('public_holidays', function (Blueprint $table) {
            $table->sid();
            $table->date('date')->unique();
            $table->string('name', 80);
            $table->boolean('is_substitute')->default(false);            // Monday after a Sunday holiday
            $table->timestamps();
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('employee_id');
            $table->date('date');
            $table->string('status', 10);                                // present | late | half_day | absent | leave | off | holiday | sick
            $table->time('clock_in')->nullable();
            $table->time('clock_out')->nullable();
            $table->decimal('hours', 5, 2)->nullable();
            $table->decimal('overtime_normal', 5, 2)->default(0);        // hours at the normal-day rate
            $table->decimal('overtime_rest', 5, 2)->default(0);          // hours on rest days / public holidays
            $table->boolean('excused')->default(false);                  // absent but not deducted
            $table->string('source', 10)->default('manual');            // manual | import | device | leave
            $table->string('note', 255)->nullable();
            $table->sidRef('recorded_by')->nullable();
            $table->sidRef('locked_by_run_id')->nullable();              // payroll run that consumed it
            $table->timestamps();
            $table->unique(['employee_id', 'date']);
            $table->index('date');
            $table->foreign('employee_id')->references('id')->on('employees')->cascadeOnDelete();
        });

        /* ====================== M021 Payroll ====================== */

        Schema::create('statutory_tables', function (Blueprint $table) {
            $table->sid();
            $table->string('code', 10);                                  // paye | nssf | shif | ahl | nita
            $table->date('effective_from');
            $table->json('data');
            $table->string('source', 255)->nullable();                   // law / gazette notice
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
            $table->unique(['code', 'effective_from']);
        });

        Schema::create('pay_items', function (Blueprint $table) {
            $table->sid();
            $table->string('code', 20)->unique();
            $table->string('name', 80);
            $table->string('kind', 10);                                  // earning | deduction
            $table->boolean('is_system')->default(false);                // BASIC, OVERTIME, ABSENCE, COMMISSION, LEAVE_HALF
            $table->boolean('taxable')->default(true);
            $table->boolean('cash')->default(true);                      // false = non-cash benefit (car, housing)
            $table->boolean('statutory_base')->default(true);            // counts toward NSSF / SHIF / AHL base
            $table->string('tax_treatment', 10)->nullable();             // pension | mortgage | prmf | insurance
            $table->boolean('deduct_from_pay')->default(true);
            $table->string('calc', 10)->default('fixed');                // fixed | percent (of basic)
            $table->boolean('is_loan')->default(false);                  // has a balance that runs down
            $table->string('remit_to', 120)->nullable();                 // SACCO / HELB / insurer, for remittance lists
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(100);
            $table->timestamps();
        });

        Schema::create('employee_pay_items', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('employee_id')->index();
            $table->sidRef('pay_item_id');
            $table->decimal('amount', 18, 2)->default(0);                // fixed KES, or % when pay item calc = percent
            $table->string('start_period', 7);                           // YYYY-MM
            $table->string('end_period', 7)->nullable();
            $table->decimal('balance', 18, 2)->nullable();               // loans: outstanding
            $table->string('reference', 60)->nullable();
            $table->boolean('is_active')->default(true);
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
            $table->foreign('employee_id')->references('id')->on('employees')->cascadeOnDelete();
            $table->foreign('pay_item_id')->references('id')->on('pay_items')->restrictOnDelete();
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();
            $table->string('period', 7);                                 // YYYY-MM
            $table->string('type', 15)->default('regular');             // regular | supplementary
            $table->sidRef('branch_id')->nullable();                     // null = all branches
            $table->date('pay_date');
            $table->string('status', 12)->default('draft')->index();     // draft | pending | approved | paid | cancelled
            $table->unsignedInteger('employees_count')->default(0);
            foreach (['gross', 'paye', 'nssf_ee', 'nssf_er', 'shif', 'ahl_ee', 'ahl_er', 'nita', 'other_deductions', 'net', 'employer_cost'] as $c) {
                $table->decimal('total_' . $c, 18, 2)->default(0);
            }
            $table->unsignedInteger('warnings_count')->default(0);
            $table->timestamp('calculated_at')->nullable();
            $table->string('payment_reference', 120)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
            $table->index(['period', 'type']);
        });

        Schema::create('payroll_inputs', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('payroll_run_id')->index();
            $table->sidRef('employee_id');
            $table->sidRef('pay_item_id');
            $table->decimal('amount', 18, 2);
            $table->string('note', 255)->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
            $table->foreign('payroll_run_id')->references('id')->on('payroll_runs')->cascadeOnDelete();
            $table->foreign('employee_id')->references('id')->on('employees')->cascadeOnDelete();
            $table->foreign('pay_item_id')->references('id')->on('pay_items')->restrictOnDelete();
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('payroll_run_id');
            $table->sidRef('employee_id');
            $table->json('snapshot');                                    // name, number, pins, bank (masked), department, title
            $table->decimal('basic', 18, 2)->default(0);
            $table->decimal('gross', 18, 2)->default(0);
            $table->decimal('non_cash', 18, 2)->default(0);
            $table->decimal('taxable_pay', 18, 2)->default(0);
            $table->decimal('tax_before_relief', 18, 2)->default(0);
            $table->decimal('personal_relief', 18, 2)->default(0);
            $table->decimal('insurance_relief', 18, 2)->default(0);
            $table->decimal('paye', 18, 2)->default(0);
            foreach (['nssf_ee_t1', 'nssf_ee_t2', 'nssf_er_t1', 'nssf_er_t2', 'shif', 'ahl_ee', 'ahl_er', 'nita', 'pension_allowable', 'other_deductions', 'total_deductions', 'net_pay', 'employer_cost'] as $c) {
                $table->decimal($c, 18, 2)->default(0);
            }
            $table->decimal('days_payable', 5, 2)->nullable();
            $table->decimal('days_absent', 5, 2)->default(0);
            $table->decimal('overtime_hours', 6, 2)->default(0);
            $table->json('warnings')->nullable();
            $table->string('hash', 64)->nullable();                      // SHA-256 of figures + lines, set on approval
            $table->timestamp('emailed_at')->nullable();
            $table->timestamps();
            $table->unique(['payroll_run_id', 'employee_id']);
            $table->index('employee_id');
            $table->foreign('payroll_run_id')->references('id')->on('payroll_runs')->cascadeOnDelete();
            $table->foreign('employee_id')->references('id')->on('employees')->restrictOnDelete();
        });

        Schema::create('payslip_lines', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('payslip_id')->index();
            $table->sidRef('pay_item_id')->nullable();
            $table->sidRef('employee_pay_item_id')->nullable();
            $table->string('code', 20);
            $table->string('name', 120);
            $table->string('kind', 10);                                  // earning | deduction | statutory | employer
            $table->decimal('quantity', 10, 2)->nullable();
            $table->decimal('rate', 18, 4)->nullable();
            $table->decimal('amount', 18, 2);
            $table->string('source', 12);                                // basic | recurring | input | attendance | leave | commission | statutory
            $table->unsignedSmallInteger('sort')->default(100);
            $table->foreign('payslip_id')->references('id')->on('payslips')->cascadeOnDelete();
        });

        Schema::table('agent_commissions', function (Blueprint $table) {
            $table->sidRef('payslip_id')->nullable()->after('paid_by');   // paid through payroll
        });

        /* ====================== M050 Backups ====================== */

        Schema::create('backup_runs', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();
            $table->string('scope', 10);                                 // database | files | full
            $table->string('trigger', 10);                               // schedule | manual
            $table->string('status', 10)->default('running')->index();   // running | succeeded | failed
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->json('artifacts')->nullable();                       // [{kind, path, bytes, sha256, encrypted}]
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->json('manifest')->nullable();                        // tables + row counts, triggers, versions
            $table->string('tier', 8)->nullable();                       // daily | weekly | monthly (retention)
            $table->string('integrity', 10)->nullable();                 // ok | mismatch | missing
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('purged_at')->nullable();
            $table->text('error')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
            $table->index('started_at');
        });

        Schema::create('restore_tests', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();
            $table->sidRef('backup_run_id')->nullable();
            $table->string('method', 10);                                // automated | manual
            $table->string('target', 120)->nullable();                   // scratch database / server
            $table->string('status', 10)->default('running');            // running | passed | failed
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();     // measured restore time (vs RTO)
            $table->json('checks')->nullable();
            $table->text('notes')->nullable();
            $table->sidRef('evidence_file_id')->nullable();
            $table->sidRef('performed_by')->nullable();
            $table->timestamps();
            $table->foreign('backup_run_id')->references('id')->on('backup_runs')->nullOnDelete();
        });

        Schema::create('backup_incidents', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();
            $table->string('kind', 20);                                  // backup_failed | stale | integrity | restore_failed | restore_overdue | disk_space | manual
            $table->string('severity', 8)->default('high');              // critical | high | medium
            $table->string('title', 190);
            $table->text('details')->nullable();
            $table->string('status', 10)->default('open')->index();      // open | resolved
            $table->string('dedupe_key', 60)->nullable()->index();       // one open incident per condition
            $table->sidRef('backup_run_id')->nullable();
            $table->text('resolution')->nullable();
            $table->sidRef('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        $this->seed();
    }

    private function seed(): void
    {
        $now = now();

        // Statutory tables in force. Sources noted; HR must update when Parliament or a gazette notice changes them.
        $tables = [
            ['paye', '2023-07-01', ['bands' => [[24000, 0.10], [8333, 0.25], [467667, 0.30], [300000, 0.325], [null, 0.35]],
                'personal_relief' => 2400, 'insurance_relief_rate' => 0.15, 'insurance_relief_cap' => 5000, 'pension_cap' => 30000,
                'mortgage_cap' => 30000, 'prmf_cap' => 15000, 'disability_exemption' => 150000, 'shif_deductible' => true, 'ahl_deductible' => true],
                'Income Tax Act (Finance Act 2023 bands); Tax Laws (Amendment) Act 2024 — SHIF, AHL deductible, pension cap 30,000 from 27 Dec 2024'],
            ['nssf', '2025-02-01', ['rate_employee' => 0.06, 'rate_employer' => 0.06, 'lel' => 8000, 'uel' => 72000], 'NSSF Act 2013, Third Schedule — Year 3'],
            ['nssf', '2026-02-01', ['rate_employee' => 0.06, 'rate_employer' => 0.06, 'lel' => 9000, 'uel' => 108000], 'NSSF Act 2013, Third Schedule — Year 4'],
            ['shif', '2024-10-01', ['rate' => 0.0275, 'minimum' => 300], 'Social Health Insurance Act 2023'],
            ['ahl',  '2024-03-19', ['rate_employee' => 0.015, 'rate_employer' => 0.015], 'Affordable Housing Act 2024'],
            ['nita', '2011-01-01', ['amount' => 50], 'Industrial Training (Training Levy) Order — KES 50 per employee per month'],
        ];
        foreach ($tables as [$code, $from, $data, $source]) {
            DB::table('statutory_tables')->insert(['id' => \App\Models\StatutoryTable::generateStringId(), 'code' => $code, 'effective_from' => $from, 'data' => json_encode($data), 'source' => $source, 'created_at' => $now, 'updated_at' => $now]);
        }

        $items = [
            // code, name, kind, system, taxable, cash, base, treatment, deduct, calc, loan, sort
            ['BASIC', 'Basic salary', 'earning', true, true, true, true, null, true, 'fixed', false, 1],
            ['HOUSE', 'House allowance', 'earning', false, true, true, true, null, true, 'fixed', false, 10],
            ['TRANSPORT', 'Transport allowance', 'earning', false, true, true, true, null, true, 'fixed', false, 11],
            ['OVERTIME', 'Overtime', 'earning', true, true, true, true, null, true, 'fixed', false, 20],
            ['COMMISSION', 'Sales commission', 'earning', true, true, true, true, null, true, 'fixed', false, 21],
            ['BONUS', 'Bonus', 'earning', false, true, true, true, null, true, 'fixed', false, 22],
            ['ARREARS', 'Salary arrears', 'earning', false, true, true, true, null, true, 'fixed', false, 23],
            ['ABSENCE', 'Unpaid absence / leave', 'earning', true, true, true, true, null, true, 'fixed', false, 30],
            ['CAR', 'Car benefit (non-cash)', 'earning', false, true, false, false, null, true, 'fixed', false, 40],
            ['PENSION', 'Pension contribution', 'deduction', false, true, true, true, 'pension', true, 'percent', false, 50],
            ['PRMF', 'Post-retirement medical fund', 'deduction', false, true, true, true, 'prmf', true, 'fixed', false, 51],
            ['MORTGAGE', 'Mortgage interest (relief claim)', 'deduction', false, true, true, true, 'mortgage', false, 'fixed', false, 52],
            ['LIFE_INS', 'Life / education insurance', 'deduction', false, true, true, true, 'insurance', true, 'fixed', false, 53],
            ['ADVANCE', 'Salary advance', 'deduction', false, true, true, true, null, true, 'fixed', true, 60],
            ['LOAN', 'Staff loan', 'deduction', false, true, true, true, null, true, 'fixed', true, 61],
            ['SACCO', 'SACCO', 'deduction', false, true, true, true, null, true, 'fixed', false, 62],
            ['HELB', 'HELB loan', 'deduction', false, true, true, true, null, true, 'fixed', true, 63],
            ['WELFARE', 'Staff welfare', 'deduction', false, true, true, true, null, true, 'fixed', false, 64],
        ];
        foreach ($items as [$code, $name, $kind, $sys, $tax, $cash, $base, $treat, $ded, $calc, $loan, $sort]) {
            DB::table('pay_items')->insert(['id' => \App\Models\PayItem::generateStringId(), 'code' => $code, 'name' => $name, 'kind' => $kind, 'is_system' => $sys, 'taxable' => $tax, 'cash' => $cash,
                'statutory_base' => $base, 'tax_treatment' => $treat, 'deduct_from_pay' => $ded, 'calc' => $calc, 'is_loan' => $loan, 'is_active' => true,
                'sort' => $sort, 'created_at' => $now, 'updated_at' => $now]);
        }

        // Employment Act 2007 minimums (s.28–30, as amended 2021). Adjust to the company's policy or CBA.
        $leave = [
            // code, name, days/yr, accrual, working days, pay rate, carry, max/request, min service months, sex, doc, negative, sort
            ['ANNUAL', 'Annual leave', 21, 'monthly', true, 1, 10, null, 0, null, false, false, 1],
            ['SICK', 'Sick leave (full pay)', 7, 'annual', true, 1, 0, null, 2, null, true, false, 2],
            ['SICK_HALF', 'Sick leave (half pay)', 7, 'annual', true, 0.5, 0, null, 2, null, true, false, 3],
            ['MATERNITY', 'Maternity leave', 90, 'none', false, 1, 0, 90, 0, 'female', true, false, 4],
            ['PATERNITY', 'Paternity leave', 14, 'none', false, 1, 0, 14, 0, 'male', true, false, 5],
            ['PREADOPT', 'Pre-adoptive leave', 30, 'none', false, 1, 0, 30, 0, null, true, false, 6],
            ['COMPASSION', 'Compassionate leave', 5, 'annual', true, 1, 0, 5, 0, null, false, false, 7],
            ['UNPAID', 'Unpaid leave', 0, 'none', true, 0, 0, null, 0, null, false, true, 8],
        ];
        foreach ($leave as [$code, $name, $days, $acc, $wd, $rate, $carry, $max, $svc, $sex, $doc, $neg, $sort]) {
            DB::table('leave_types')->insert(['id' => \App\Models\LeaveType::generateStringId(), 'code' => $code, 'name' => $name, 'days_per_year' => $days, 'accrual' => $acc, 'working_days' => $wd,
                'pay_rate' => $rate, 'carry_forward_max' => $carry, 'max_per_request' => $max, 'min_service_months' => $svc, 'sex' => $sex,
                'requires_document' => $doc, 'allow_negative' => $neg, 'is_active' => true, 'sort' => $sort, 'created_at' => $now, 'updated_at' => $now]);
        }

        foreach (['Technical' => ['Diesel engine diagnostics', 'Electrical / auto-electrics', 'Isuzu dealer certification'],
                  'licence'   => ['Driving licence — class B', 'Driving licence — class C (trucks)', 'Forklift operation'],
                  'certification' => ['First aid', 'Fire marshal']] as $cat => $names) {
            foreach ($names as $n) {
                DB::table('skills')->insert(['id' => \App\Models\Skill::generateStringId(), 'name' => $n, 'category' => strtolower($cat), 'requires_certificate' => $cat !== 'Technical', 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('agent_commissions', fn (Blueprint $t) => $t->dropColumn('payslip_id'));
        foreach (['backup_incidents', 'restore_tests', 'backup_runs', 'payslip_lines', 'payslips', 'payroll_inputs', 'payroll_runs', 'employee_pay_items', 'pay_items',
                  'statutory_tables', 'attendance_records', 'public_holidays', 'leave_ledger', 'leave_requests', 'leave_types', 'employee_skills', 'skills',
                  'employee_documents', 'employee_change_requests', 'employee_events', 'employee_contacts', 'employees', 'departments'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
