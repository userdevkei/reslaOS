<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Integrations\IntegrationManager;
use App\Integrations\Support\Brevo;
use App\Integrations\Support\IntegrationHttp;
use App\Models\EmailSuppression;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Addresses Brevo reports as undeliverable. Releasing one also removes it from Brevo's blocked list. */
class EmailSuppressionController extends Controller
{
    public function index(Request $request): View
    {
        $show = $request->input('show', 'active');

        return view('integrations.email-suppressions', [
            'rows' => EmailSuppression::with('releaser')->when($show === 'active', fn ($q) => $q->active())
                ->when($show === 'released', fn ($q) => $q->whereNotNull('released_at'))->latest('last_event_at')->limit(2000)->get(),
            'show' => $show,
            'brevo' => app(IntegrationManager::class)->get('email')->driver === 'brevo',
        ]);
    }

    public function release(Request $request, EmailSuppression $suppression, IntegrationManager $integrations, IntegrationHttp $http): RedirectResponse
    {
        $data = $request->validate(['release_note' => ['required', 'string', 'max:255']]);
        abort_if($suppression->released_at, 422, 'Already released.');

        // Brevo keeps its own block on the address; without removing it there, mail would still be "blocked".
        $email = $integrations->get('email');
        $note = '';
        if ($email->enabled && $email->driver === 'brevo') {
            $r = $http->send($email, 'brevo.unblock', 'DELETE', Brevo::BASE . '/smtp/blockedContacts/' . rawurlencode($suppression->email), [
                'headers' => Brevo::headers((string) $email->setting('api_key')), 'retries' => 1,
            ]);
            if (! $r->successful() && $r->status() !== 404) {
                return back()->with('error', 'Not released: ' . Brevo::error($r->json(), $r->status(), $r->body()));
            }
            $note = ' Brevo block removed.';
        }

        $suppression->forceFill(['released_at' => now(), 'released_by' => $request->user()->id, 'release_note' => $data['release_note']])->save();
        audit('email.suppression_released', "{$suppression->email} released from the email suppression list", $suppression,
            ['released_at' => null], ['released_at' => now()->toIso8601String()], ['note' => $data['release_note']]);

        return back()->with('status', "{$suppression->email} released.{$note}");
    }
}
