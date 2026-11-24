@extends('layouts.app')

@section('title', 'Add semester')

@section('content')
    <header class="hero">
        <a class="back" href="{{ route('admin.semesters.index') }}">← Semesters</a>
        <h1>Add semester</h1>
        <p>Attach the term to a school year and set its dates.</p>
    </header>

    <section class="section panel">
        @if ($schoolYears->isEmpty())
            <div class="alert info">
                <strong>Add a school year first.</strong>
                Semesters belong to a school year. <a href="{{ route('admin.school-years.create') }}">Create a school year</a>.
            </div>
        @else
            <form class="form" method="POST" action="{{ route('admin.semesters.store') }}">
                @csrf
                <div class="form-grid">
                    <div class="field span-2">
                        <label for="school_year_id">School year</label>
                        <select id="school_year_id" name="school_year_id" required>
                            <option value="">Choose a school year</option>
                            @foreach ($schoolYears as $schoolYear)
                                <option value="{{ $schoolYear->id }}" @selected((string) old('school_year_id') === (string) $schoolYear->id)>{{ $schoolYear->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field span-2">
                        <label for="name">Semester name</label>
                        <input id="name" name="name" value="{{ old('name') }}" placeholder="e.g. Fall" required autofocus>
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
                    <button type="submit" class="button">Create semester</button>
                    <a class="button secondary" href="{{ route('admin.semesters.index') }}">Cancel</a>
                </div>
            </form>
        @endif
    </section>
@endsection
