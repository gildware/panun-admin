@push('script')
<script src="{{ asset('assets/admin-module/js/manual-call-log-wrapup.js') }}?v={{ @filemtime(public_path('assets/admin-module/js/manual-call-log-wrapup.js')) ?: time() }}"></script>
@endpush
