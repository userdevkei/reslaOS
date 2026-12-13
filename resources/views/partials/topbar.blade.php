@php $me = auth()->user(); @endphp
<header class="topbar">
    <button type="button" class="btn btn-ghost btn-icon menu-toggle" data-sidebar-toggle aria-label="Open menu" aria-controls="sidebar">
        <x-icon name="menu"/>
    </button>

    <div class="topbar-title">
        @hasSection('page-title') @yield('page-title') @else @yield('title') @endif
    </div>

    <div class="topbar-actions">
        <button type="button" class="btn btn-ghost btn-icon" data-theme-toggle aria-label="Toggle dark mode">
            <x-icon name="moon" class="show-light"/><x-icon name="sun" class="show-dark"/>
        </button>

        @php $nav = app(\App\Support\NavCounts::class); $unread = $nav->unread(); @endphp
        <div class="dropdown bell" data-dropdown>
            <button type="button" class="btn btn-ghost btn-icon bell-btn" data-dropdown-trigger aria-haspopup="true" aria-expanded="false" aria-label="Notifications{{ $unread ? ' (' . $unread . ' unread)' : '' }}">
                <x-icon name="bell"/>
                @if ($unread)<span class="bell-count">{{ $unread > 99 ? '99+' : $unread }}</span>@endif
            </button>
            <div class="dropdown-menu bell-menu" role="menu">
                <div class="dropdown-header bell-head">
                    <strong>Notifications</strong>
                    @if ($unread)
                        <form method="POST" action="{{ route('notifications.read-all') }}">@csrf<button type="submit" class="btn btn-ghost btn-sm">Mark all read</button></form>
                    @endif
                </div>
                @forelse ($nav->latest() as $n)
                    <a class="bell-item {{ $n->read_at ? '' : 'unread' }} bell-{{ $n->level }}" href="{{ route('notifications.open', $n) }}" role="menuitem">
                        <span class="bell-title">{{ $n->title }}</span>
                        @if ($n->body)<span class="bell-body">{{ \Illuminate\Support\Str::limit($n->body, 110) }}</span>@endif
                        <span class="bell-time">{{ $n->created_at?->diffForHumans() }}</span>
                    </a>
                @empty
                    <div class="bell-empty muted small">No notifications yet.</div>
                @endforelse
                <div class="bell-foot">
                    <a href="{{ route('tasks.index') }}">My tasks{{ ($t = $nav->tasks()) ? ' (' . $t . ')' : '' }}</a>
                    <a href="{{ route('notifications.index') }}">All notifications</a>
                </div>
            </div>
        </div>

        <div class="dropdown" data-dropdown>
            <button type="button" class="user-btn" data-dropdown-trigger aria-haspopup="true" aria-expanded="false">
                <span class="avatar">{{ $me->initials }}</span>
                <span class="user-name">{{ $me->first_name }} {{ $me->last_name }}</span>
                <x-icon name="chevron-down"/>
            </button>
            <div class="dropdown-menu" role="menu">
                <div class="dropdown-header">
                    <strong>{{ $me->name }}</strong>
                    <div class="muted small">{{ $me->email }}</div>
                </div>
                <a class="dropdown-item" href="{{ route('profile.show') }}" role="menuitem"><x-icon name="users"/> My profile</a>
                <a class="dropdown-item" href="{{ route('profile.show', 'security') }}" role="menuitem"><x-icon name="lock"/> Change password</a>
                @can('settings.manage')
                    <a class="dropdown-item" href="{{ route('settings.edit', 'preferences') }}" role="menuitem"><x-icon name="sliders"/> System preferences</a>
                @endcan
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="dropdown-item" role="menuitem"><x-icon name="logout"/> Sign out</button>
                </form>
            </div>
        </div>
    </div>
</header>
