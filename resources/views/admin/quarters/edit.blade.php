@extends('layouts.app')

@section('title', 'Edit quarter')

@section('content')
    <header class="hero">
        <a class="back" href="{{ route('admin.quarters.index') }}">← Quarters</a>
        <h1>Edit {{ $quarter->name }}</h1>
        <p>Update the semester, dates, or active status.</p>
    </header>

    <section class="section panel">
        <form class="form" method="POST" action="{{ route('admin.quarters.update', $quarter) }}">
            @csrf
            @method('PUT')
            <div class="form-grid">
                <div class="field span-2">
                    <label for="semester_id">Semester</label>
                    <select id="semester_id" name="semester_id" required>
                        @foreach ($semesters as $semester)
                            <option value="{{ $semester->id }}" @selected((string) old('semester_id', $quarter->semester_id) === (string) $semester->id)>
                                {{ $semester->name }}@if ($semester->schoolYear) · {{ $semester->schoolYear->name }}@endif
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="field span-2">
                    <label for="name">Quarter name</label>
                    <input id="name" name="name" value="{{ old('name', $quarter->name) }}" required autofocus>
                </div>
                <div class="field">
                    <label for="start_date">Start date <small>(optional)</small></label>
                    <input id="start_date" type="date" name="start_date" value="{{ old('start_date', $quarter->start_date?->toDateString()) }}">
                </div>
                <div class="field">
                    <label for="end_date">End date <small>(optional)</small></label>
                    <input id="end_date" type="date" name="end_date" value="{{ old('end_date', $quarter->end_date?->toDateString()) }}">
                </div>
            </div>
            <label class="checkbox-row">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $quarter->is_active))>
                Active quarter
            </label>
            <div class="actions" style="margin-top:0;">
                <button type="submit" class="button">Save changes</button>
                <a class="button secondary" href="{{ route('admin.quarters.index') }}">Cancel</a>
            </div>
        </form>
    </section>
@endsection
