<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** One-off clean-up: keep the oldest open eTIMS task per invoice, close the repeats created before tasks were de-duplicated. */
return new class extends Migration {
    public function up(): void
    {
        $open = DB::table('tasks')->whereIn('type', ['etims_failed', 'etims_manual'])->whereIn('status', ['open', 'in_progress'])
            ->orderBy('created_at')->get(['id', 'type', 'subject_type', 'subject_id']);
        $keep = [];
        $close = [];
        foreach ($open as $t) {
            $k = $t->type . '|' . $t->subject_type . '|' . $t->subject_id;
            if (isset($keep[$k])) {
                $close[] = $t->id;
            } else {
                $keep[$k] = true;
            }
        }
        foreach (array_chunk($close, 500) as $ids) {
            DB::table('tasks')->whereIn('id', $ids)->update(['status' => 'cancelled', 'completed_at' => now(), 'completion_note' => 'Duplicate eTIMS task closed automatically']);
        }
    }

    public function down(): void {}
};
