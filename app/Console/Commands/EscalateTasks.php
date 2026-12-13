<?php

namespace App\Console\Commands;

use App\Services\Workflow\TaskService;
use Illuminate\Console\Command;

class EscalateTasks extends Command
{
    protected $signature = 'tasks:escalate';

    protected $description = 'Flag tasks past their SLA and escalate them';

    public function handle(TaskService $tasks): int
    {
        $n = $tasks->escalate();
        $this->info($n ? "{$n} task(s) escalated." : 'Nothing overdue to escalate.');

        return self::SUCCESS;
    }
}
