@extends('layouts.app')

@section('title', 'Teachers')

@section('content')
    <header class="hero with-action">
        <div>
            <p class="auth-kicker">People</p>
            <h1>Teachers</h1>
            <p>Provision a school-managed teacher account and share a one-time activation link.</p>
        </div>
        <a class="button secondary" href="{{ route('admin.classes.index') }}">Class setup</a>
    </header>

    <div class="split">
        <section class="section panel" aria-labelledby="add-teacher">
            <div class="section-heading"><h2 id="add-teacher">Add a teacher</h2></div>
            <form class="form" method="POST" action="{{ route('admin.teachers.store') }}">
                @csrf
                <div class="field">
                    <label for="teacher-name">Full name</label>
                    <input id="teacher-name" name="name" value="{{ old('name') }}" autocomplete="name" required>
                </div>
                <div class="field">
                    <label for="teacher-email">Email address</label>
                    <input id="teacher-email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required>
                </div>
                <div>
                    <button type="submit" class="button">Create teacher account</button>
                </div>
            </form>
        </section>

        <section class="section panel" aria-labelledby="activation-explainer">
            <div class="section-heading"><h2 id="activation-explainer">How activation works</h2></div>
            <ol class="list" style="list-style:decimal;padding-left:1.2rem;">
                <li style="display:list-item;">The account is created inactive with an unusable random password.</li>
                <li style="display:list-item;">The app stores only a SHA-256 hash of the activation token.</li>
                <li style="display:list-item;">You copy the one-time link and send it to the teacher directly.</li>
                <li style="display:list-item;">The teacher sets a password, and the link stops working.</li>
            </ol>
            <p class="muted" style="margin-top:1rem;margin-bottom:0;">
                Links expire after 48 hours. The app never claims to send email because it does not.
            </p>
        </section>
    </div>

    <section class="section" aria-labelledby="teacher-list">
        <div class="section-heading">
            <h2 id="teacher-list">All teachers</h2>
            <span class="badge">{{ $users->count() }} total</span>
        </div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">Email</th>
                        <th scope="col">Status</th>
                        <th scope="col">Activation expires</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr>
                            <th scope="row">{{ $user->name }}</th>
                            <td>{{ $user->email }}</td>
                            <td>
                                @if ($user->is_active)
                                    <span class="badge active">Active</span>
                                @else
                                    <span class="badge pending">Pending activation</span>
                                @endif
                            </td>
                            <td>
                                @if ($user->is_active)
                                    <span class="muted">—</span>
                                @elseif ($user->activation_expires_at && $user->activation_expires_at->isFuture())
                                    {{ $user->activation_expires_at->diffForHumans() }}
                                @else
                                    <span class="muted">Expired</span>
                                @endif
                            </td>
                            <td>
                                <div class="table-actions">
                                    @unless ($user->is_active)
                                        <form method="POST" action="{{ route('admin.users.activation-link', $user) }}">
                                            @csrf
                                            <button type="submit" class="button secondary">Generate link</button>
                                        </form>
                                    @else
                                        <span class="muted">No action needed</span>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted">No teacher accounts yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
