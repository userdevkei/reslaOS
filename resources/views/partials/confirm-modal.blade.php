{{-- Used by any <form data-confirm="Message" data-confirm-button="Delete" data-confirm-tone="danger|primary"> --}}
<div class="modal" id="confirm-modal" role="dialog" aria-modal="true" aria-labelledby="confirm-title" hidden>
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-card">
        <h3 class="modal-title" id="confirm-title">Please confirm</h3>
        <p class="modal-text" data-confirm-text></p>
        <div class="modal-actions">
            <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
            <button type="button" class="btn btn-danger" data-confirm-ok>Confirm</button>
        </div>
    </div>
</div>
