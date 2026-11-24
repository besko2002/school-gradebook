@extends('layouts.app')

@section('title', 'Semesters')

@section('content')
    <header class="hero with-action">
        <div>
            <p class="auth-kicker">Academic setup</p>
            <h1>Semesters</h1>
            <p>Split each school year into teaching terms.</p>
        </div>
        <a class="button" href="{{ route('admin.semesters.create') }}">Add semester</a>
    </header>

    <section class="section" aria-labelledby="semester-list">
        <div class="section-heading">
            <h2 id="semester-list">All semesters</h2>
            <span class="badge">{{ $semesters->count() }} total</span>
        </div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Semester</th>
                        <th scope="col">School year</th>
                        <th scope="col">Start</th>
                        <th scope="col">End</th>
                        <th scope="col">Quarters</th>
                        <th scope="col">Status</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($semesters as $semester)
                        <tr>
                            <th scope="row">{{ $semester->name }}</th>
                            <td>{{ $semester->schoolYear?->name ?? '—' }}</td>
                            <td>{{ $semester->start_date?->toFormattedDateString() ?? '—' }}</td>
                            <td>{{ $semester->end_date?->toFormattedDateString() ?? '—' }}</td>
                            <td class="number">{{ $semester->quarters_count }}</td>
                            <td>
                                @if ($semester->is_active)
                                    <span class="badge active">Active</span>
                                @else
                                    <span class="badge">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a class="button secondary" href="{{ route('admin.semesters.edit', $semester) }}">Edit</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="muted">No semesters yet. Add the first one.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
