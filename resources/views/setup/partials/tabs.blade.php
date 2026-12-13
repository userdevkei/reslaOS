@if (count($siblings) > 1)
    <nav class="tabs" aria-label="{{ $resource->plural() }} section">
        <a href="{{ route('setup.hub') }}" class="tab"><x-icon name="arrow-left"/> Setup</a>
        @foreach ($siblings as $sibling)
            <a href="{{ route('setup.index', $sibling->key()) }}" class="tab {{ $sibling->key() === $resource->key() ? 'active' : '' }}"
               @if ($sibling->key() === $resource->key()) aria-current="page" @endif>
                <x-icon :name="$sibling->icon()"/> {{ $sibling->plural() }}
            </a>
        @endforeach
    </nav>
@endif
