@extends('layouts.app')

@section('title', 'Edit semester')

@section('content')
    <header class="hero">
        <a class="back" href="{{ route('admin.semesters.index') }}">← Semesters</a>
        <h1>Edit {{ $semester->name }}</h1>
        <p>Update the school year, dates, or active status.</p>
    </header>

    <section class="section panel">
        <form class="form" method="POST" action="{{ route('admin.semesters.update', $semester) }}">
            @csrf
            @method('PUT')
            <div class="form-grid">
                <div class="field span-2">
                    <label for="school_year_id">School year</label>
                    <select id="school_year_id" name="school_year_id" required>
                        @foreach ($schoolYears as $schoolYear)
                            <option value="{{ $schoolYear->id }}" @selected((string) old('school_year_id', $semester->school_year_id) === (string) $schoolYear->id)>{{ $schoolYear->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field span-2">
                    <label for="name">Semester name</label>
                    <input id="name" name="name" value="{{ old('name', $semester->name) }}" required autofocus>
                </div>
                <div class="field">
                    <label for="start_date">Start date <small>(optional)</small></label>
                    <input id="start_date" type="date" name="start_date" value="{{ old('start_date', $semester->start_date?->toDateString()) }}">
                </div>
                <div class="field">
                    <label for="end_date">End date <small>(optional)</small></label>
                    <input id="end_date" type="date" name="end_date" value="{{ old('end_date', $semester->end_date?->toDateString()) }}">
                </div>
            </div>
            <label class="checkbox-row">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $semester->is_active))>
                Active semester
            </label>
            <div class="actions" style="margin-top:0;">
                <button type="submit" class="button">Save changes</button>
                <a class="button secondary" href="{{ route('admin.semesters.index') }}">Cancel</a>
            </div>
        </form>
    </section>
@endsection
