@extends('layouts.app')

@section('title', 'Add quarter')

@section('content')
    <header class="hero">
        <a class="back" href="{{ route('admin.quarters.index') }}">← Quarters</a>
        <h1>Add quarter</h1>
        <p>Attach the grading period to a semester.</p>
    </header>

    <section class="section panel">
        @if ($semesters->isEmpty())
            <div class="alert info">
                <strong>Add a semester first.</strong>
                Quarters belong to a semester. <a href="{{ route('admin.semesters.create') }}">Create a semester</a>.
            </div>
        @else
            <form class="form" method="POST" action="{{ route('admin.quarters.store') }}">
                @csrf
                <div class="form-grid">
                    <div class="field span-2">
                        <label for="semester_id">Semester</label>
                        <select id="semester_id" name="semester_id" required>
                            <option value="">Choose a semester</option>
                            @foreach ($semesters as $semester)
                                <option value="{{ $semester->id }}" @selected((string) old('semester_id') === (string) $semester->id)>
                                    {{ $semester->name }}@if ($semester->schoolYear) · {{ $semester->schoolYear->name }}@endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field span-2">
                        <label for="name">Quarter name</label>
                        <input id="name" name="name" value="{{ old('name') }}" placeholder="e.g. Q1" required autofocus>
                    </div>
                    <div class="field">
                        <label for="start_date">Start date <small>(optional)</small></label>
                        <input id="start_date" type="date" name="start_date" value="{{ old('start_date') }}">
                    </div>
                    <div class="field">
                        <label for="end_date">End date <small>(optional)</small></label>
                        <input id="end_date" type="date" name="end_date" value="{{ old('end_date') }}">
                    </div>
                </div>
                <div class="actions" style="margin-top:0;">
                    <button type="submit" class="button">Create quarter</button>
                    <a class="button secondary" href="{{ route('admin.quarters.index') }}">Cancel</a>
                </div>
            </form>
        @endif
    </section>
@endsection
