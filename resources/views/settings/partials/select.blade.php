@php $current = (string) old($name, $values[$name] ?? ''); @endphp
<div class="form-group">
    <label class="label" for="f_{{ $name }}">{{ $label }}</label>
    <select id="f_{{ $name }}" name="{{ $name }}" class="input @error($name) is-invalid @enderror">
        @foreach ($options[$name] as $value => $text)
            <option value="{{ $value }}" @selected($current === (string) $value)>{{ $text }}</option>
        @endforeach
    </select>
    @if (! empty($hint))<span class="hint">{{ $hint }}</span>@endif
    @error($name)<span class="error">{{ $message }}</span>@enderror
</div>
