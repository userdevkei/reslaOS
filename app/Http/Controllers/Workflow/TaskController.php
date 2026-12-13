<?php

namespace App\Http\Controllers\Workflow;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\User;
use App\Services\Access\AccessService;
use App\Services\Workflow\TaskService;
use App\Support\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** My tasks: mine + the queues of permissions I hold. Everyone has this page; tasks.view_all sees everybody's. */
class TaskController extends Controller
{
    /** urgent 4 · high 3 · normal 2 · low 1 — so priority sorts by importance, not alphabetically. */
    private const PRIORITY_RANK = "CASE priority WHEN 'urgent' THEN 4 WHEN 'high' THEN 3 WHEN 'normal' THEN 2 WHEN 'low' THEN 1 ELSE 0 END";

    public function __construct(private TaskService $tasks, private AccessService $access) {}

    public function index(Request $request): View
    {
        return view('tasks.index', [
            'users'   => Gate::allows('tasks.manage') ? User::where('is_active', true)->orderBy('first_name')->get() : collect(),
            'counts'  => [
                'mine'    => $this->visible($request)->open()->count(),
                'overdue' => $this->visible($request)->open()->where('due_at', '<', now())->count(),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = (Gate::allows('tasks.view_all') && $request->input('scope') === 'all' ? Task::query() : $this->visible($request))
            ->with(['assignee', 'creator', 'completer']);

        match ($request->input('status') ?: 'all') {
            'open'    => $query->open(),
            'overdue' => $query->open()->where('due_at', '<', now()),
            'done'    => $query->whereIn('status', ['done', 'cancelled']),
            default   => null,
        };
        if (filled($type = $request->input('type'))) {
            $query->where('type', $type);
        }

        $me = $request->user();
        $canManage = Gate::allows('tasks.manage');

        return DataTable::respond($request, $query, [
            'task'     => ['search' => ['number', 'title', 'body'], 'order' => 'title'],
            'type'     => ['order' => 'type'],
            'created'  => ['order' => 'created_at'],
            'who'      => [],
            'due'      => ['order' => 'due_at'],
            'priority' => ['order' => fn (Builder $q, string $dir) => $q->orderByRaw(self::PRIORITY_RANK . ' ' . $dir)],
            'status'   => ['order' => 'status'],
        ], fn (Task $t) => [
            'task'     => ($t->url ? '<a href="' . e($t->url) . '" class="strong">' . e($t->title) . '</a>' : '<span class="strong">' . e($t->title) . '</span>')
                        . '<div class="muted small task-sub"' . ($t->body ? ' title="' . e($t->body) . '"' : '') . '><span class="mono">' . e($t->number) . '</span>' . ($t->body ? ' · ' . e(self::brief($t->body)) : '') . '</div>',
            'type'     => e(Task::TYPES[$t->type] ?? $t->type),
            'created'  => e(local_datetime($t->created_at)) . '<div class="muted small">' . e($t->created_at?->diffForHumans()) . '</div>',
            'who'      => $t->assignee ? e($t->assignee->name) : '<span class="muted">Queue</span><div class="muted small mono">' . e($t->assignee_permission) . '</div>',
            'due'      => $t->due_at ? '<span class="' . ($t->isOverdue() ? 'text-danger strong' : '') . '">' . e(local_datetime($t->due_at)) . '</span>'
                          . '<div class="muted small">' . e($t->due_at->diffForHumans()) . '</div>' : '<span class="muted">—</span>',
            'priority' => '<span class="badge' . (['urgent' => ' badge-danger', 'high' => ' badge-warning'][$t->priority] ?? '') . '">' . e(Task::PRIORITIES[$t->priority] ?? $t->priority) . '</span>',
            'status'   => $t->statusBadge() . ($t->completed_at ? '<div class="muted small">' . e($t->completer?->name ?? 'System') . ' · ' . e(local_datetime($t->completed_at)) . '</div>' : ''),
            'actions'  => view('tasks.partials.actions', ['t' => $t, 'me' => $me, 'canManage' => $canManage])->render(),
        ], fn (Builder $q) => $q->orderByDesc('created_at')->orderByRaw(self::PRIORITY_RANK . ' desc'));   // newest first, then most urgent
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title'       => ['required', 'string', 'max:190'],
            'body'        => ['nullable', 'string', 'max:2000'],
            'assignee_id' => ['required', Rule::exists('users', 'id')->where('is_active', true)],
            'priority'    => ['required', Rule::in(array_keys(Task::PRIORITIES))],
            'due_at'      => ['nullable', 'date', 'after:now'],
        ]);

        $task = $this->tasks->open([
            'type' => 'manual', 'title' => $data['title'], 'body' => $data['body'] ?? null, 'assignee_id' => $data['assignee_id'],
            'priority' => $data['priority'], 'due_hours' => isset($data['due_at']) ? max(1, (int) ceil(now()->diffInMinutes($data['due_at']) / 60)) : null,
        ], $request->user());

        return back()->with('status', "Task {$task->number} created.");
    }

    public function action(Request $request, Task $task, string $action): RedirectResponse
    {
        $me = $request->user();
        $mine = $task->assignee_id === $me->id || ($task->assignee_id === null && $task->assignee_permission && Gate::allows($task->assignee_permission));
        abort_unless($mine || Gate::allows('tasks.manage'), 403);

        $note = $request->validate(['note' => ['nullable', 'string', 'max:500'], 'assignee_id' => ['nullable', Rule::exists('users', 'id')]]);

        match ($action) {
            'claim'    => $this->tasks->claim($task, $me),
            'complete' => $this->tasks->complete($task, $me, $note['note'] ?? null),
            'cancel'   => Gate::allows('tasks.manage') || $task->created_by === $me->id
                            ? $this->tasks->cancel($task, $me, $note['note'] ?? 'Cancelled')
                            : abort(403),
            'reassign' => Gate::allows('tasks.manage') ? $this->tasks->reassign($task, User::findOrFail($note['assignee_id'] ?? ''), $me) : abort(403),
            default    => abort(404),
        };

        return back()->with('status', "{$task->number}: " . ['claim' => 'it is yours now.', 'complete' => 'done.', 'cancel' => 'cancelled.', 'reassign' => 'reassigned.'][$action]);
    }

    private function visible(Request $request): Builder
    {
        return Task::query()->visibleTo($request->user(), $this->access->heldKeys($request->user()));
    }

    /** One short line for the list: first sentence of the first line, max 55 chars (full text on hover). */
    private static function brief(string $body): string
    {
        $line = trim((string) strtok($body, "\n"));
        $first = preg_split('/(?<=[.!?])\s+/', $line, 2)[0] ?? $line;

        return \Illuminate\Support\Str::limit(rtrim($first, '.'), 55);
    }
}
