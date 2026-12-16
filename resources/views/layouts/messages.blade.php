@if (session('success'))
    <div class="alert success" role="status">{{ session('success') }}</div>
@endif
@if (session('info'))
    <div class="alert info" role="status">{{ session('info') }}</div>
@endif
@if (session('error'))
    <div class="alert error" role="alert">{{ session('error') }}</div>
@endif
@if ($errors->any())
    <div class="alert error" role="alert">
        <strong>Please check the form.</strong>
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
