@extends('layouts.app')
@section('title', 'Guardian link issued')
@section('content')
<header class="hero"><h1>Guardian access link issued</h1><p>{{ $guardian->name }} · {{ $guardian->email }}</p></header>
<section class="activation-callout"><h2>Copy this one-time link now</h2><p>Share it directly and securely with the verified guardian. It cannot be recovered later. No email has been sent. Previous links and guardian sessions are invalidated.</p>
<div class="field"><label for="guardian-access-url">Guardian access link</label><input id="guardian-access-url" type="text" readonly value="{{ $accessUrl }}" onclick="this.select()"></div>
<p>Access expires {{ $guardian->access_expires_at->toIso8601String() }}. Redemption creates a separate read-only session until that expiry.</p>
</section>
<a class="button secondary" href="{{ route('admin.guardians.show', $guardian) }}">Back to guardian access</a>
@endsection
