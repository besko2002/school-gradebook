@extends('layouts.app')

@section('title', 'Add school year')

@section('content')
    <header class="hero">
        <a class="back" href="{{ route('admin.school-years.index') }}">← School years</a>
        <h1>Add school year</h1>
        <p>Give the year a clear name, such as 2026–2027, and optional dates.</p>
    </header>

    <section class="section panel">
        <form class="form" method="POST" action="{{ route('admin.school-years.store') }}">
            @csrf
            <div class="form-grid">
                <div class="field span-2">
                    <label for="name">School year name</label>
                    <input id="name" name="name" value="{{ old('name') }}" placeholder="e.g. 2026–2027" required autofocus>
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
                <button type="submit" class="button">Create school year</button>
                <a class="button secondary" href="{{ route('admin.school-years.index') }}">Cancel</a>
            </div>
        </form>
    </section>
@endsection
