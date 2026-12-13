@php $url = brand_asset($key); @endphp
<div class="form-group">
    <label class="label" for="f_{{ $key }}">{{ $label }}</label>
    <div class="upload">
        <div class="upload-preview {{ ! empty($dark) ? 'dark' : '' }}">
            <img id="p_{{ $key }}" @if ($url) src="{{ $url }}" @else hidden @endif alt="">
            @unless ($url)<x-icon name="image" class="placeholder muted"/>@endunless
        </div>
        <div class="upload-body">
            <input id="f_{{ $key }}" type="file" name="{{ $key }}" accept="{{ $accept }}" data-preview="p_{{ $key }}">
            <span class="hint">{{ $hint }}</span>
            @if ($url)
                <label class="check small"><input type="checkbox" name="remove_{{ $key }}" value="1"> Remove current file</label>
            @endif
            @error($key)<span class="error">{{ $message }}</span>@enderror
        </div>
    </div>
</div>
