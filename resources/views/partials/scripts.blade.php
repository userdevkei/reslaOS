{{-- Order matters (all deferred, so execution order is preserved): jQuery → DataTables → Choices → app. --}}
<script src="{{ asset('vendor/jquery/jquery.min.js') }}?v=3.7.1" defer></script>
<script src="{{ asset('vendor/datatables/dataTables.min.js') }}?v=2.3.8" defer></script>
<script src="{{ asset('vendor/choices/choices.min.js') }}?v=11.2.4" defer></script>
<script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script>
