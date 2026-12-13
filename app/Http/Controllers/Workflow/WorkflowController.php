<?php

namespace App\Http\Controllers\Workflow;

use App\Http\Controllers\Controller;
use App\Services\Workflow\WorkflowEngine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Generic transition endpoint for every configured workflow: POST /workflow/{workflow}/{id}/{transition} */
class WorkflowController extends Controller
{
    public function transition(Request $request, string $workflow, string $id, string $transition, WorkflowEngine $engine): RedirectResponse
    {
        $def = config("workflows.definitions.{$workflow}");
        abort_unless($def && isset($def['transitions'][$transition]) && empty($def['transitions'][$transition]['hidden']), 404);

        $subject = $def['model']::findOrFail($id);
        $note    = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;

        $state = $engine->apply($subject, $workflow, $transition, $request->user(), $note);
        [$label] = $engine->stateLabel($workflow, $state);
        $pending = $engine->pendingApproval($subject, $workflow);

        return back()->with('status', ($def['transitions'][$transition]['label'] ?? ucfirst($transition)) . ' — done. '
            . ($pending ? 'Waiting for ' . ($pending->currentStep()['label'] ?? 'approval') . '.' : 'Now ' . strtolower($label) . '.'));
    }
}
