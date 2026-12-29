<select class="form-select js-select mb-2" aria-label="Pick a next step" data-lp-action-picker data-target="{{ $target }}" data-placeholder="Pick a next step…">
    <option value=""></option>
    @foreach(\Modules\LeadManagement\Support\LeadProgressCatalog::NEXT_ACTIONS as $key => $label)
        @continue($key === 'other')
        <option value="{{ $label }}">{{ $label }}</option>
    @endforeach
</select>
@once
    @push('script')
    <script>
    (function () {
        function apply(picker) {
            var t = document.getElementById(picker.dataset.target);
            if (!t || !picker.value) return;
            t.value = picker.value;
            t.dispatchEvent(new Event('input', { bubbles: true }));
            t.dispatchEvent(new Event('change', { bubbles: true }));
            picker.value = '';
            if (window.jQuery && jQuery(picker).hasClass('select2-hidden-accessible')) {
                jQuery(picker).val(null).trigger('change');
            }
        }
        document.addEventListener('change', function (e) {
            if (e.target && e.target.matches('[data-lp-action-picker]')) apply(e.target);
        });
        if (window.jQuery) {
            jQuery(document).on('select2:select', '[data-lp-action-picker]', function () { apply(this); });
        }
    })();
    </script>
    @endpush
@endonce
