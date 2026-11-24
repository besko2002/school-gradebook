@extends('layouts.app')

@section('title', 'Edit section')

@section('content')
    <header class="hero">
        <a class="back" href="{{ route('admin.sections.index') }}">← Sections</a>
        <h1>Edit {{ $section->name }}</h1>
        <p>Update the section name, placement, or active status.</p>
    </header>

    <section class="section panel">
        <form class="form" method="POST" action="{{ route('admin.sections.update', $section) }}">
            @csrf
            @method('PUT')
            <div class="form-grid">
                <div class="field">
                    <label for="name">Section name</label>
                    <input id="name" name="name" value="{{ old('name', $section->name) }}" required autofocus>
                </div>
                <div class="field">
                    <label for="program_level">Program level <small>(optional)</small></label>
                    <input id="program_level" name="program_level" value="{{ old('program_level', $section->program_level) }}">
                </div>
                <div class="field">
                    <label for="school_year_id">School year <small>(optional)</small></label>
                    <select id="school_year_id" name="school_year_id">
                        <option value="">No school year</option>
                        @foreach ($schoolYears as $schoolYear)
                            <option value="{{ $schoolYear->id }}" @selected((string) old('school_year_id', $section->school_year_id) === (string) $schoolYear->id)>{{ $schoolYear->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="semester_id">Semester <small>(optional)</small></label>
                    <select id="semester_id" name="semester_id">
                        <option value="">No semester</option>
                        @foreach ($semesters as $semester)
                            <option value="{{ $semester->id }}" @selected((string) old('semester_id', $section->semester_id) === (string) $semester->id)>
                                {{ $semester->name }}@if ($semester->schoolYear) · {{ $semester->schoolYear->name }}@endif
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="field span-2">
                    <label for="quarter_id">Quarter <small>(optional)</small></label>
                    <select id="quarter_id" name="quarter_id">
                        <option value="">No quarter</option>
                        @foreach ($quarters as $quarter)
                            <option value="{{ $quarter->id }}" @selected((string) old('quarter_id', $section->quarter_id) === (string) $quarter->id)>
                                {{ $quarter->name }}@if ($quarter->semester) · {{ $quarter->semester->name }}@endif
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
            <label class="checkbox-row">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $section->is_active))>
                Active section
            </label>
            <div class="actions" style="margin-top:0;">
                <button type="submit" class="button">Save changes</button>
                <a class="button secondary" href="{{ route('admin.sections.index') }}">Cancel</a>
            </div>
        </form>
    </section>
@endsection
