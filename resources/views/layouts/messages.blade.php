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
@if (session('activation_url'))
    <div class="activation-callout">
        <div class="activation-callout-head">
            <span class="activation-badge">One-time activation link</span>
            <strong>{{ session('activation_name') }}</strong>
        </div>
        <p>
            Share this link directly with the account holder. It expires in 48 hours and works once.
            <strong>The app does not send email</strong>, so copy the link now — it cannot be recovered later.
        </p>
        <label class="sr-only" for="activation-url">Activation link</label>
        <input id="activation-url" type="text" value="{{ session('activation_url') }}" readonly onclick="this.select()">
    </div>
@endif
