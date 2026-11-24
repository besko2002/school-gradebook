@extends('layouts.app')

@section('title', 'School years')

@section('content')
    <header class="hero with-action">
        <div>
            <p class="auth-kicker">Academic setup</p>
            <h1>School years</h1>
            <p>Define the top-level academic year. Semesters and sections hang from it.</p>
        </div>
        <a class="button" href="{{ route('admin.school-years.create') }}">Add school year</a>
    </header>

    <section class="section" aria-labelledby="school-year-list">
        <div class="section-heading">
            <h2 id="school-year-list">All school years</h2>
            <span class="badge">{{ $schoolYears->count() }} total</span>
        </div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th scope="col">School year</th>
                        <th scope="col">Start</th>
                        <th scope="col">End</th>
                        <th scope="col">Semesters</th>
                        <th scope="col">Sections</th>
                        <th scope="col">Status</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($schoolYears as $schoolYear)
                        <tr>
                            <th scope="row">{{ $schoolYear->name }}</th>
                            <td>{{ $schoolYear->start_date?->toFormattedDateString() ?? '—' }}</td>
                            <td>{{ $schoolYear->end_date?->toFormattedDateString() ?? '—' }}</td>
                            <td class="number">{{ $schoolYear->semesters_count }}</td>
                            <td class="number">{{ $schoolYear->sections_count }}</td>
                            <td>
                                @if ($schoolYear->is_active)
                                    <span class="badge active">Active</span>
                                @else
                                    <span class="badge">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a class="button secondary" href="{{ route('admin.school-years.edit', $schoolYear) }}">Edit</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="muted">No school years yet. Add the first one.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
