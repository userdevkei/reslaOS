<div class="sig-box" data-signature="{{ $name ?? 'signature' }}"><label class="label">{{ $label ?? 'Signature' }}</label><canvas></canvas>
    <div class="small muted">Sign with a finger, stylus or mouse. <button type="button" class="btn btn-ghost btn-sm" data-signature-clear>Clear</button></div>
    @error($name ?? 'signature')<span class="error">{{ $message }}</span>@enderror</div>
