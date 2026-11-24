@extends('layouts.app')

@section('title', 'Quarters')

@section('content')
    <header class="hero with-action">
        <div>
            <p class="auth-kicker">Academic setup</p>
            <h1>Quarters</h1>
            <p>Nest quarters beneath a semester to mark grading periods.</p>
        </div>
        <a class="button" href="{{ route('admin.quarters.create') }}">Add quarter</a>
    </header>

    <section class="section" aria-labelledby="quarter-list">
        <div class="section-heading">
            <h2 id="quarter-list">All quarters</h2>
            <span class="badge">{{ $quarters->count() }} total</span>
        </div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Quarter</th>
                        <th scope="col">Semester</th>
                        <th scope="col">School year</th>
                        <th scope="col">Start</th>
                        <th scope="col">End</th>
                        <th scope="col">Status</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($quarters as $quarter)
                        <tr>
                            <th scope="row">{{ $quarter->name }}</th>
                            <td>{{ $quarter->semester?->name ?? '—' }}</td>
                            <td>{{ $quarter->semester?->schoolYear?->name ?? '—' }}</td>
                            <td>{{ $quarter->start_date?->toFormattedDateString() ?? '—' }}</td>
                            <td>{{ $quarter->end_date?->toFormattedDateString() ?? '—' }}</td>
                            <td>
                                @if ($quarter->is_active)
                                    <span class="badge active">Active</span>
                                @else
                                    <span class="badge">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a class="button secondary" href="{{ route('admin.quarters.edit', $quarter) }}">Edit</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="muted">No quarters yet. Add the first one.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
