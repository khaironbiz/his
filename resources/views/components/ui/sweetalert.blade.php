@php
    $hisFlashNotifications = [];

    $successMessage = session('success') ?? session('status');
    if (is_string($successMessage) && trim($successMessage) !== '') {
        $hisFlashNotifications[] = [
            'icon' => 'success',
            'title' => 'Berhasil',
            'text' => $successMessage,
        ];
    }

    $warningMessage = session('warning');
    if (is_string($warningMessage) && trim($warningMessage) !== '') {
        $hisFlashNotifications[] = [
            'icon' => 'warning',
            'title' => 'Peringatan',
            'text' => $warningMessage,
        ];
    }

    $infoMessage = session('info');
    if (is_string($infoMessage) && trim($infoMessage) !== '') {
        $hisFlashNotifications[] = [
            'icon' => 'info',
            'title' => 'Informasi',
            'text' => $infoMessage,
        ];
    }

    $errorMessage = session('error');
    if (is_string($errorMessage) && trim($errorMessage) !== '') {
        $hisFlashNotifications[] = [
            'icon' => 'error',
            'title' => 'Gagal',
            'text' => $errorMessage,
        ];
    }

    if (isset($errors) && $errors->any()) {
        $allErrors = array_values(array_unique(array_filter(
            $errors->all(),
            static fn (mixed $msg): bool => is_string($msg) && trim($msg) !== ''
        )));

        if ($allErrors !== []) {
            $hisFlashNotifications[] = [
                'icon' => 'error',
                'title' => 'Gagal',
                'text' => $allErrors[0],
                'items' => $allErrors,
            ];
        }
    }
@endphp

@if ($hisFlashNotifications !== [])
    <script type="application/json" id="his-flash-notifications">@json($hisFlashNotifications)</script>
@endif
