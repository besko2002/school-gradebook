@extends('layouts.auth')
@section('title', 'Open guardian access')
@section('content')
<p class="auth-kicker">Guardian portal · Read only</p><h1>Open guardian access</h1><p>This one-time school-issued link opens a separate guardian session. Only actively linked students’ published semester cards will be visible.</p>
<form method="POST" action="{{ route('guardian.redeem', $token) }}">@csrf<button class="button">Open guardian portal</button></form>
<p class="auth-note">Keep this link private. It is consumed only when you press the button. If access expires or is revoked, ask the school for a replacement.</p>
@endsection
