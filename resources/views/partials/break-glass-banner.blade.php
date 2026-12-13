@auth
    @php($bgActive = app(\App\Services\Access\AccessService::class)->breakGlass(auth()->user()))
    @if ($bgActive)
        <div class="alert alert-error" style="margin:0 0 1rem;display:flex;justify-content:space-between;align-items:center;gap:1rem">
            <span><strong>Emergency access active</strong> until {{ local_datetime($bgActive->expires_at) }} — every action is flagged for review.</span>
            <form method="POST" action="{{ route('access.break-glass.end', $bgActive) }}">@csrf<button class="btn btn-secondary btn-sm">End now</button></form>
        </div>
    @endif
@endauth
