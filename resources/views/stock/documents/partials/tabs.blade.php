@if (count($types) > 1)
    <nav class="tabs" aria-label="Stock operations">
        @foreach ($types as $key => $t)
            <a href="{{ route('stock.documents.index', $key) }}" class="tab {{ $key === $current ? 'active' : '' }}" @if ($key === $current) aria-current="page" @endif>
                <x-icon :name="$t['icon']"/> {{ $t['plural'] }}
            </a>
        @endforeach
    </nav>
@endif
