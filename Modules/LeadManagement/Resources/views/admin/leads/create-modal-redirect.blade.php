<!DOCTYPE html>
<html>
<head><meta charset="utf-8"><title>{{ translate('Add_New_Lead') }}</title></head>
<body data-lead-create-redirect="{{ $url }}">
    <script>
        window.top.location.href = @json($url);
    </script>
</body>
</html>
