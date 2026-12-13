{{-- Possible duplicates. $selectable = offer "use this one" radios (supplier create form). --}}
@if ($candidates->isNotEmpty())
    @php $block = config('parties.match.block'); $strong = $candidates->contains(fn ($c) => $c['score'] >= $block); @endphp
    <div class="notice {{ $strong ? 'notice-warning' : '' }} dupes">
        <x-icon name="alert"/>
        <div class="stack-sm w-100">
            <span class="strong">{{ $strong ? 'This looks like an organisation that already exists.' : 'Similar records already exist.' }}</span>
            <table class="table table-sm fs-sm mb-0">
                <tbody>
                @foreach ($candidates as $c)
                    @php $p = $c['party']; @endphp
                    <tr>
                        @if (! empty($selectable))
                            <td class="w-1"><input type="radio" name="party_id" value="{{ $p->id }}" id="dup_{{ $p->id }}" @checked(old('party_id') === $p->id) aria-label="Use {{ $p->display_name }}"></td>
                        @endif
                        <td>
                            <label for="dup_{{ $p->id }}" class="strong mb-0">{{ $p->display_name }}</label>
                            <div class="muted small">{{ collect([$p->kra_pin, $p->phone, $p->email, $p->city])->filter()->implode(' · ') }}</div>
                        </td>
                        <td class="small">{{ implode(', ', $c['reasons']) }}</td>
                        <td class="small">
                            @foreach ($p->suppliers as $s)<span class="badge">{{ $s->code }} · {{ \App\Models\Supplier::STATUSES[$s->status][0] ?? $s->status }}</span>@endforeach
                            {{ $p->suppliers->isEmpty() ? ($p->rolesLabel() ?: '—') : '' }}
                        </td>
                        <td class="text-end"><span class="badge {{ $c['score'] >= $block ? 'badge-danger' : 'badge-warning' }}">{{ $c['score'] }}%</span></td>
                        @can('parties.view')<td class="text-end"><a href="{{ route('parties.show', $p) }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">View</a></td>@endcan
                    </tr>
                @endforeach
                </tbody>
            </table>
            @if (! empty($selectable))
                <span class="small muted">Pick the existing record to link to it (its details are kept; blanks are filled from this form), or confirm it is a different one.</span>
            @endif
            @if ($strong)
                <label class="check small"><input type="checkbox" name="confirm_new" value="1" @checked(old('confirm_new'))> This is a different organisation — create a new record anyway</label>
            @endif
        </div>
    </div>
@endif
