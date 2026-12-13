<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FND-03 Workflow, approvals & events.
 *
 *  workflow_instances   current state of a subject in a configured state machine (config/workflows.php)
 *  workflow_history     append-only transitions (who, when, from → to, note)
 *  approval_requests    multi-level approvals (levels by amount, each its own permission + limit)
 *  tasks                work items with SLA due dates, breach flag and escalation level
 *  outbox_events        transactional outbox: events written with the business change, delivered by a worker
 *  outbox_deliveries    one row per event × handler — retries never re-run a handler that already succeeded
 *  user_notifications   in-app notifications (bell)
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('workflow_instances', function (Blueprint $table) {
            $table->sid();
            $table->string('workflow', 50);
            $table->string('subject_type', 100);
            $table->sidRef('subject_id');
            $table->string('state', 40);
            $table->string('previous_state', 40)->nullable();
            $table->json('context')->nullable();
            $table->sidRef('entered_by')->nullable();          // who moved it into the current state (maker-checker)
            $table->timestamp('entered_at')->nullable();
            $table->timestamps();

            $table->unique(['workflow', 'subject_type', 'subject_id'], 'workflow_instances_subject');
            $table->index(['workflow', 'state']);
        });

        Schema::create('workflow_history', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('instance_id')->index();
            $table->string('transition', 40);
            $table->string('from_state', 40)->nullable();
            $table->string('to_state', 40);
            $table->sidRef('actor_id')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at', 6);

            $table->foreign('instance_id')->references('id')->on('workflow_instances')->restrictOnDelete();
        });

        Schema::create('approval_requests', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();
            $table->string('workflow', 50);
            $table->string('subject_type', 100);
            $table->sidRef('subject_id');
            $table->string('subject_label', 190)->nullable();
            $table->string('url', 255)->nullable();
            $table->decimal('amount', 18, 2)->nullable();          // KES, for level selection and limits
            $table->string('status', 20)->default('pending')->index(); // pending | approved | rejected | cancelled
            $table->json('steps');                                  // [{level, label, permission, status, decided_by, decided_at, note}]
            $table->unsignedTinyInteger('current_level')->default(1);
            $table->sidRef('requested_by')->nullable();
            $table->sidRef('branch_id')->nullable();
            $table->string('reason', 500)->nullable();
            $table->sidRef('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();
            $table->string('type', 40)->index();                    // approval | receive_transfer | document_expiry | incident | follow_up | manual
            $table->string('title', 190);
            $table->text('body')->nullable();
            $table->string('subject_type', 100)->nullable();
            $table->sidRef('subject_id')->nullable();
            $table->string('url', 255)->nullable();
            $table->sidRef('assignee_id')->nullable();              // a person…
            $table->string('assignee_permission', 80)->nullable();  // …or everyone holding this permission (queue)
            $table->sidRef('branch_id')->nullable();                // queue limited to a branch
            $table->sidRef('approval_request_id')->nullable();
            $table->string('priority', 10)->default('normal');      // low | normal | high | urgent
            $table->string('status', 20)->default('open')->index(); // open | in_progress | done | cancelled
            $table->timestamp('due_at')->nullable()->index();
            $table->timestamp('breached_at')->nullable();
            $table->unsignedTinyInteger('escalation_level')->default(0);
            $table->timestamp('last_escalated_at')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->sidRef('completed_by')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('completion_note', 500)->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id']);
            $table->index(['assignee_id', 'status']);
            $table->index(['assignee_permission', 'status']);
        });

        Schema::create('outbox_events', function (Blueprint $table) {
            $table->sid();
            $table->string('event', 80)->index();                   // e.g. purchase_order.approved
            $table->string('aggregate_type', 100)->nullable();
            $table->sidRef('aggregate_id')->nullable();
            $table->json('payload');
            $table->string('status', 20)->default('pending');       // pending | processing | done | failed | dead
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at')->useCurrent();
            $table->timestamp('reserved_until')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->sidRef('actor_id')->nullable();
            $table->timestamp('created_at', 6)->useCurrent();

            $table->index(['status', 'available_at']);
            $table->index(['aggregate_type', 'aggregate_id']);
        });

        Schema::create('outbox_deliveries', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('event_id');
            $table->string('handler', 190);
            $table->string('status', 20);                           // done | failed
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'handler']);
            $table->foreign('event_id')->references('id')->on('outbox_events')->cascadeOnDelete();
        });

        Schema::create('user_notifications', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('user_id');
            $table->string('type', 40)->default('info');
            $table->string('level', 10)->default('info');           // info | success | warning | danger
            $table->string('title', 190);
            $table->string('body', 1000)->nullable();
            $table->string('url', 255)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'read_at']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared("CREATE TRIGGER workflow_history_no_update BEFORE UPDATE ON workflow_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'workflow_history is append-only'");
            DB::unprepared("CREATE TRIGGER workflow_history_no_delete BEFORE DELETE ON workflow_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'workflow_history is append-only'");
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS workflow_history_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS workflow_history_no_delete');
        foreach (['user_notifications', 'outbox_deliveries', 'outbox_events', 'tasks', 'approval_requests', 'workflow_history', 'workflow_instances'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
