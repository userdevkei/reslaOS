@extends('layouts.app')
@section('title', ($record->exists ? $resource->label($record) : 'New ' . strtolower($resource->singular())))

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('setup.index', $resource->key()) }}" class="back-link"><x-icon name="arrow-left"/> Back to {{ strtolower($resource->plural()) }}</a>
            <h1>{{ $record->exists ? $resource->label($record) : 'New ' . strtolower($resource->singular()) }}</h1>
            <p>{{ $resource->description() }}</p>
        </div>
    </div>

    @include('setup.partials.tabs')

    <div class="settings-grid">
        <form method="POST" action="{{ $record->exists ? route('setup.update', [$resource->key(), $record->getKey()]) : route('setup.store', $resource->key()) }}"
              class="stack" data-loading novalidate autocomplete="off">
            @csrf
            @if ($record->exists) @method('PUT') @endif

            <div class="card">
                <div class="card-header"><h2 class="card-title">{{ $resource->singular() }} details</h2></div>
                <div class="card-body">
                    <div class="form-grid">
                        @foreach ($fields as $name => $field)
                            @php
                                $type    = $field['type'] ?? 'text';
                                $id      = 'f_' . $name;
                                $stored  = $record->exists ? (isset($field['value']) ? ($field['value'])($record) : $record->getAttribute($name)) : ($field['default'] ?? null);
                                $current = old($name, $stored);
                            @endphp

                            @if ($type === 'switch')
                                @include('partials.forms.switch', ['name' => $name, 'label' => $field['label'], 'checked' => (bool) $current, 'hint' => $field['hint'] ?? null, 'disabled' => ! $canEdit])
                                @continue
                            @endif

                            <div class="form-group {{ ! empty($field['full']) || $type === 'textarea' ? 'span-2' : '' }}" @if (! empty($field['show_if'])) data-show-if="{{ $field['show_if'] }}" @endif>
                                <label class="label" for="{{ $id }}">{{ $field['label'] }}@if (! empty($field['required'])) <span class="req">*</span>@endif</label>

                                @if ($type === 'multiselect')
                                    <select id="{{ $id }}" name="{{ $name }}[]" multiple class="@error($name) is-invalid @enderror" @disabled(! $canEdit)
                                            @if (! empty($field['placeholder'])) data-placeholder="{{ $field['placeholder'] }}" @endif>
                                        @foreach (($field['options'])() as $value => $label)
                                            <option value="{{ $value }}" @selected(in_array((string) $value, array_map('strval', (array) $current), true))>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                @elseif ($type === 'select')
                                    <select id="{{ $id }}" name="{{ $name }}" class="@error($name) is-invalid @enderror" @disabled(! $canEdit)>
                                        @if (array_key_exists('empty', $field))<option value="">{{ $field['empty'] }}</option>@endif
                                        @foreach (($field['options'])() as $value => $label)
                                            <option value="{{ $value }}" @selected((string) $current === (string) $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                @elseif ($type === 'textarea')
                                    <textarea id="{{ $id }}" name="{{ $name }}" rows="3" class="input @error($name) is-invalid @enderror" @disabled(! $canEdit)>{{ $current }}</textarea>
                                @else
                                    <input id="{{ $id }}" name="{{ $name }}" value="{{ $current }}"
                                           type="{{ ['decimal' => 'number', 'number' => 'number', 'email' => 'email', 'tel' => 'tel', 'url' => 'url'][$type] ?? 'text' }}"
                                           @if ($type === 'decimal') step="any" @endif
                                           @if ($type === 'number') step="1" @endif
                                           @if (! empty($field['placeholder'])) placeholder="{{ $field['placeholder'] }}" @endif
                                           class="input @error($name) is-invalid @enderror {{ $name === 'code' ? 'text-upper mono' : '' }}" @disabled(! $canEdit)>
                                @endif

                                @if (! empty($field['hint']))<span class="hint">{{ $field['hint'] }}</span>@endif
                                @error($name)<span class="error">{{ $message }}</span>@enderror
                                @error($name . '.*')<span class="error">{{ $message }}</span>@enderror
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            @if ($canEdit)
                <div class="form-actions">
                    <a href="{{ route('setup.index', $resource->key()) }}" class="btn btn-secondary">Cancel</a>
                    @unless ($record->exists)
                        <button type="submit" name="add_another" value="1" class="btn btn-secondary">Save and add another</button>
                    @endunless
                    <button type="submit" class="btn btn-primary" data-loading-text="Saving…"><x-icon name="check"/> Save</button>
                </div>
            @endif
        </form>

        @if ($record->exists)
            <div class="stack">
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Record</h2></div>
                    <div class="card-body">
                        <dl class="kv">
                            <dt>ID</dt><dd class="mono">{{ $record->getKey() }}</dd>
                            <dt>Created</dt><dd>{{ local_datetime($record->created_at) }}</dd>
                            <dt>Updated</dt><dd>{{ local_datetime($record->updated_at) }}</dd>
                        </dl>
                    </div>
                </div>

                @can('audit.view')
                    @php $history = method_exists($record, 'audits') ? $record->audits()->limit(8)->get() : collect(); @endphp
                    <div class="card">
                        <div class="card-header"><h2 class="card-title">Recent changes</h2></div>
                        @if ($history->isEmpty())
                            <div class="empty">No changes recorded yet.</div>
                        @else
                            <ul class="activity-list">
                                @foreach ($history as $log)
                                    <li>
                                        <span class="badge badge-{{ $log->event_tone }}">{{ $log->event_label }}</span>
                                        <a href="{{ route('audit.show', $log) }}" class="activity-text">{{ $log->description }}</a>
                                        <span class="muted small">{{ $log->causer_name ?? 'System' }} · {{ local_datetime($log->created_at) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endcan

                @if ($canEdit)
                    <div class="card">
                        <div class="card-body">
                            <form method="POST" action="{{ route('setup.destroy', [$resource->key(), $record->getKey()]) }}"
                                  data-confirm="Delete {{ strtolower($resource->singular()) }} &quot;{{ $resource->label($record) }}&quot;? Records in use cannot be deleted — deactivate them instead." data-confirm-button="Delete">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-ghost-danger btn-block"><x-icon name="trash"/> Delete {{ strtolower($resource->singular()) }}</button>
                            </form>
                        </div>
                    </div>
                @endif
            </div>
        @endif
    </div>
@endsection
