@php $disabled = ! ($canEdit ?? true); @endphp
<div class="repeater-row" data-repeater-row>
    <div>
        <input type="text" name="features[{{ $i }}][label]" value="{{ $f['label'] ?? '' }}" maxlength="120" class="input @error("features.$i.label") is-invalid @enderror" placeholder="Feature name" aria-label="Feature name" @disabled($disabled)>
        @error("features.$i.label")<span class="error">{{ $message }}</span>@enderror
    </div>
    <input type="text" name="features[{{ $i }}][value]" value="{{ $f['value'] ?? '' }}" maxlength="500" class="input" placeholder="Value" aria-label="Value" @disabled($disabled)>
    <input type="text" name="features[{{ $i }}][unit]" value="{{ $f['unit'] ?? '' }}" maxlength="20" class="input" placeholder="mm" aria-label="Unit" @disabled($disabled)>
    <input type="text" name="features[{{ $i }}][source]" value="{{ $f['source'] ?? '' }}" maxlength="120" class="input" placeholder="Source" aria-label="Source" @disabled($disabled)>
    @unless ($disabled)
        <button type="button" class="btn btn-ghost-danger btn-sm" data-repeater-remove aria-label="Remove feature"><x-icon name="trash"/></button>
    @else
        <span></span>
    @endunless
</div>
