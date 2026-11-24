@extends('layouts.app')
@section('title', 'Guardians')
@section('content')
<header class="hero"><p class="auth-kicker">People · Read-only report access</p><h1>Guardians</h1><p>Verify the relationship with school records before linking a guardian. Access is limited to linked students’ published semester cards.</p></header>
<section class="panel section"><h2>Add a guardian</h2>
<form class="form" method="POST" action="{{ route('admin.guardians.store') }}">@csrf
<div class="form-grid">
<div class="field"><label for="guardian-name">Guardian name</label><input id="guardian-name" name="name" value="{{ old('name') }}" required maxlength="255"></div>
<div class="field"><label for="guardian-email">Contact email</label><input id="guardian-email" type="email" name="email" value="{{ old('email') }}" required maxlength="255"></div>
</div>
<fieldset class="panel"><legend>Link students (choose one or more)</legend>
@forelse ($students as $student)<label class="checkbox-row"><input type="checkbox" name="student_ids[]" value="{{ $student->id }}" @checked(in_array($student->id, old('student_ids', [])))> {{ $student->name }} · {{ $student->student_number ?? $student->email }}</label>
@empty<p>Provision a student first.</p>@endforelse
</fieldset>
<div><button class="button" @disabled($students->isEmpty())>Create guardian</button></div>
</form></section>
<section class="section"><h2>Guardian profiles</h2><div class="table-scroll"><table><thead><tr><th>Guardian</th><th>Contact</th><th>Linked students</th><th>Access</th><th>Manage</th></tr></thead><tbody>
@forelse ($guardians as $guardian)<tr><th>{{ $guardian->name }}</th><td>{{ $guardian->email }}</td><td>{{ $guardian->links_count }}</td><td><span class="badge {{ $guardian->accessIsActive() ? 'active' : 'pending' }}">{{ $guardian->revoked_at ? 'Revoked' : ($guardian->accessIsActive() ? 'Active' : 'Not issued / expired') }}</span></td><td><a href="{{ route('admin.guardians.show', $guardian) }}">Manage access</a></td></tr>
@empty<tr><td colspan="5">No guardians linked yet.</td></tr>@endforelse
</tbody></table></div></section>
@endsection
