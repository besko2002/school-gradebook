@extends('layouts.app')

@section('title', 'Sections')

@section('content')
    <header class="hero with-action">
        <div>
            <p class="auth-kicker">Academic setup</p>
            <h1>Sections</h1>
            <p>Group classes by program level and term. Classes link to a section during class setup.</p>
        </div>
        <a class="button" href="{{ route('admin.sections.create') }}">Add section</a>
    </header>

    <section class="section" aria-labelledby="section-list">
        <div class="section-heading">
            <h2 id="section-list">All sections</h2>
            <span class="badge">{{ $sections->count() }} total</span>
        </div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Section</th>
                        <th scope="col">Program level</th>
                        <th scope="col">School year</th>
                        <th scope="col">Semester</th>
                        <th scope="col">Quarter</th>
                        <th scope="col">Classes</th>
                        <th scope="col">Status</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sections as $section)
                        <tr>
                            <th scope="row">{{ $section->name }}</th>
                            <td>{{ $section->program_level ?? '—' }}</td>
                            <td>{{ $section->schoolYear?->name ?? '—' }}</td>
                            <td>{{ $section->semester?->name ?? '—' }}</td>
                            <td>{{ $section->quarter?->name ?? '—' }}</td>
                            <td class="number">{{ $section->classrooms_count }}</td>
                            <td>
                                @if ($section->is_active)
                                    <span class="badge active">Active</span>
                                @else
                                    <span class="badge">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a class="button secondary" href="{{ route('admin.sections.edit', $section) }}">Edit</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="muted">No sections yet. Add the first one.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
