<?php

namespace App\Http\Controllers\Access;

use App\Http\Controllers\Controller;
use App\Models\BreakGlassSession;
use App\Services\Access\AccessService;
use App\Services\Access\BreakGlassService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** X-05 emergency access: start / end your own session; reviewers see all sessions and close them out. */
class BreakGlassController extends Controller
{
    public function __construct(private BreakGlassService $bg) {}

    public function index(Request $request): View
    {
        $review = Gate::allows('access.review');
        abort_unless($review || app(AccessService::class)->allows($request->user(), 'access.break_glass') || $request->user()->is_platform_admin, 403);

        return view('access.break-glass', ['review' => $review,
            'active' => app(AccessService::class)->breakGlass($request->user()),
            'sessions' => BreakGlassSession::with('user', 'reviewer')->when(! $review, fn ($q) => $q->where('user_id', $request->user()->id))->latest('started_at')->limit(200)->get(),
            'max' => (int) config('access.break_glass_max_minutes', 240)]);
    }

    public function start(Request $request): RedirectResponse
    {
        abort_unless(app(AccessService::class)->allows($request->user(), 'access.break_glass'), 403);
        $d = $request->validate(['reason' => ['required', 'string', 'min:15', 'max:500'], 'reference' => ['nullable', 'string', 'max:120'],
            'minutes' => ['required', 'integer', 'min:15', 'max:' . (int) config('access.break_glass_max_minutes', 240)]],
            ['reason.min' => 'Describe the emergency (at least 15 characters).']);
        $s = $this->bg->start($request->user(), $d['reason'], $d['reference'] ?? null, (int) $d['minutes']);

        return redirect()->route('dashboard')->with('status', 'Emergency access active until ' . $s->expires_at->timezone(setting('preferences.timezone') ?: config('app.timezone'))->format('H:i') . '. Every action is flagged for review.');
    }

    public function end(Request $request, BreakGlassSession $session): RedirectResponse
    {
        abort_unless($session->user_id === $request->user()->id || Gate::allows('access.review'), 403);
        $this->bg->end($session, $request->user());

        return back()->with('status', 'Emergency access ended.');
    }

    public function review(Request $request, BreakGlassSession $session): RedirectResponse
    {
        abort_unless(Gate::allows('access.review'), 403);
        $d = $request->validate(['outcome' => ['required', Rule::in(['justified', 'not_justified'])], 'note' => ['nullable', 'string', 'max:500', 'required_if:outcome,not_justified']]);
        $this->bg->review($session, $d['outcome'], $d['note'] ?? null, $request->user());

        return back()->with('status', 'Review recorded.');
    }
}
