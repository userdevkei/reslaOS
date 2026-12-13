<div class="repeater-row portal-req-row" data-repeater-row>
    <input type="text" name="lines[{{ $i }}][part_number]" class="input" maxlength="60" value="{{ $l['part_number'] ?? '' }}" placeholder="Part number" aria-label="Part number">
    <div>
        <input type="text" name="lines[{{ $i }}][description]" class="input @error("lines.{$i}.description") is-invalid @enderror" maxlength="255" value="{{ $l['description'] ?? '' }}" placeholder="e.g. Front brake pads, NQR" aria-label="Description" required>
        @error("lines.{$i}.description")<span class="error">{{ $message }}</span>@enderror
    </div>
    <input type="number" name="lines[{{ $i }}][quantity]" class="input" min="0.01" step="any" value="{{ $l['quantity'] ?? 1 }}" aria-label="Quantity" required>
    <button type="button" class="btn btn-ghost-danger btn-sm" data-repeater-remove aria-label="Remove line"><x-icon name="trash"/></button>
</div>
