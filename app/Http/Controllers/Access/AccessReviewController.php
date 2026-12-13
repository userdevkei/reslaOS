<?php

namespace App\Http\Controllers\Access;

use App\Http\Controllers\Controller;
use App\Models\AccessReview;
use App\Models\User;
use App\Services\Access\AccessReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** NF-04: who can do what, duty conflicts, dormant accounts, and the reviewer's sign-off. */
class AccessReviewController extends Controller
{
    public function __construct(private AccessReviewService $reviews) {}

    public function index(): View
    {
        $rows = $this->reviews->rows();

        return view('access.reviews', [
            'rows'    => $rows,
            'stats'   => ['users' => $rows->count(), 'due' => $rows->where('due', true)->count(),
                          'conflicts' => $rows->filter(fn ($r) => $r['conflicts'])->count(), 'dormant' => $rows->where('dormant', true)->count()],
            'history' => AccessReview::with(['user', 'reviewer'])->latest('reviewed_at')->limit(50)->get(),
        ]);
    }

    public function store(Request $request, User $user): RedirectResponse
    {
        $d = $request->validate(['outcome' => ['required', Rule::in(array_keys(AccessReview::OUTCOMES))], 'note' => ['nullable', 'string', 'max:500', 'required_unless:outcome,keep']]);
        $this->reviews->review($user, $d['outcome'], $d['note'] ?? null, $request->user());

        return back()->with('status', "Access review recorded for {$user->name}.");
    }
}
