@extends('layouts.app')

@section('title', 'Class setup')

@section('content')
    <header class="hero with-action">
        <div>
            <p class="auth-kicker">Classes</p>
            <h1>Class setup</h1>
            <p>Create a class, assign its teacher, and enroll students. Access follows the current assignment.</p>
        </div>
        <a class="button secondary" href="{{ route('admin.teachers') }}">Provision a teacher</a>
    </header>

    <section class="section panel" aria-labelledby="create-class">
        <div class="section-heading"><h2 id="create-class">Create a class</h2></div>
        <form class="form" method="POST" action="{{ route('admin.classes.store') }}">
            @csrf
            <div class="form-grid">
                <div class="field">
                    <label for="class-name">Class name</label>
                    <input id="class-name" name="name" value="{{ old('name') }}" placeholder="e.g. Algebra I" required>
                </div>
                <div class="field">
                    <label for="class-code">Class code <small>(optional)</small></label>
                    <input id="class-code" name="code" value="{{ old('code') }}" placeholder="e.g. MATH-101">
                </div>
                <div class="field">
                    <label for="class-semester">Term</label>
                    @if ($semesters->isNotEmpty())
                        <select id="class-semester" name="semester_id" required>
                            <option value="">Choose a term</option>
                            @foreach ($semesters as $semester)
                                <option value="{{ $semester->id }}" @selected((string) old('semester_id') === (string) $semester->id)>
                                    {{ $semester->name }}@if ($semester->schoolYear) · {{ $semester->schoolYear->name }}@endif
                                </option>
                            @endforeach
                        </select>
                    @else
                        <small><a href="{{ route('admin.semesters.create') }}">Add a semester</a> before creating a school-managed class.</small>
                    @endif
                </div>
                <div class="field">
                    <label for="class-section">Section <small>(optional)</small></label>
                    <select id="class-section" name="section_id">
                        <option value="">No section</option>
                        @foreach ($sections as $section)
                            <option value="{{ $section->id }}" @selected((string) old('section_id') === (string) $section->id)>
                                {{ $section->name }}@if ($section->program_level) · {{ $section->program_level }}@endif
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="actions" style="margin-top:0;">
                <button type="submit" class="button">Create class</button>
                @if ($semesters->isEmpty() || $sections->isEmpty())
                    <small class="muted">Tip: set up the academic calendar and sections first for richer class records.</small>
                @endif
            </div>
        </form>
    </section>

    <section class="section" aria-labelledby="class-list">
        <div class="section-heading">
            <h2 id="class-list">All classes</h2>
            <span class="badge">{{ $classes->count() }} total</span>
        </div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Class</th>
                        <th scope="col">Term</th>
                        <th scope="col">Section</th>
                        <th scope="col">Teacher</th>
                        <th scope="col">Students</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($classes as $classroom)
                        <tr>
                            <th scope="row">
                                <a href="{{ route('admin.classes.show', $classroom) }}">{{ $classroom->name }}</a>
                                <br><small>{{ $classroom->code }}</small>
                            </th>
                            <td>{{ $classroom->semester }}</td>
                            <td>{{ $classroom->section?->name ?? '—' }}</td>
                            <td>
                                @if ($classroom->teacher)
                                    {{ $classroom->teacher->name }}
                                @else
                                    <span class="badge pending">Unassigned</span>
                                @endif
                            </td>
                            <td class="number">{{ $classroom->enrollments_count }}</td>
                            <td>
                                <div class="table-actions">
                                    <a class="button secondary" href="{{ route('admin.classes.show', $classroom) }}">Set up</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="muted">No classes yet. Create the first one above.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
