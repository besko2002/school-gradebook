@extends('layouts.app')
@section('title', $guardian->name.' · Guardian access')
@section('content')
<header class="hero"><a class="back" href="{{ route('admin.guardians.index') }}">← Guardians</a><h1>{{ $guardian->name }}</h1><p>{{ $guardian->email }} · Guardian access: {{ $guardian->revoked_at ? 'Revoked' : ($guardian->accessIsActive() ? 'Active' : 'Not issued / expired') }}</p>
@if ($guardian->access_expires_at)<p>Access expires {{ $guardian->access_expires_at->toIso8601String() }}. {{ $guardian->redeemed_at ? 'Link redeemed.' : 'Link not redeemed.' }}</p>@endif</header>
<div class="split">
<section class="panel section"><h2>Issue or renew access</h2><p>Renewal invalidates the old link and all existing guardian sessions. The new link works once; viewing its landing page does not use it.</p>
<form class="form" method="POST" action="{{ route('admin.guardians.issue', $guardian) }}">@csrf
<div class="field"><label for="days">Access duration (days)</label><input id="days" type="number" name="days" min="1" max="90" value="30" required><small>1–90 days; the session cannot outlive this expiry.</small></div>
<div><button class="button">Issue / renew access link</button></div></form></section>
<section class="panel section"><h2>Revoke all guardian access</h2><p>Blocks unused links and already-open guardian sessions on their next request. Student relationships are retained for administrative review.</p>
<form method="POST" action="{{ route('admin.guardians.revoke', $guardian) }}">@csrf<button class="button danger">Revoke guardian access</button></form></section>
</div>
<section class="panel section"><h2>Linked students</h2><div class="table-scroll section"><table><thead><tr><th>Student</th><th>Status</th><th>Action</th></tr></thead><tbody>
@foreach ($guardian->links as $link)<tr><th>{{ $link->student->name }} · {{ $link->student->student_number }}</th><td>{{ $link->revoked_at ? 'Revoked relationship' : 'Active relationship' }}</td><td>@unless ($link->revoked_at)<form method="POST" action="{{ route('admin.guardians.unlink', [$guardian, $link]) }}">@csrf<button class="button secondary">Revoke student link</button></form>@endunless</td></tr>@endforeach
</tbody></table></div>
<form class="form" method="POST" action="{{ route('admin.guardians.link', $guardian) }}">@csrf
<div class="field"><label for="student-id">Add or restore student link</label><select id="student-id" name="student_id" required><option value="">Choose student</option>@foreach ($students as $student)<option value="{{ $student->id }}">{{ $student->name }} · {{ $student->student_number ?? $student->email }}</option>@endforeach</select></div>
<div><button class="button">Link student</button></div></form>
</section>
@endsection
