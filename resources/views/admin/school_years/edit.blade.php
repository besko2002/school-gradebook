@extends('layouts.app')

@section('title', 'Edit school year')

@section('content')
    <header class="hero">
        <a class="back" href="{{ route('admin.school-years.index') }}">← School years</a>
        <h1>Edit {{ $schoolYear->name }}</h1>
        <p>Update the year name, dates, or active status.</p>
    </header>

    <section class="section panel">
        <form class="form" method="POST" action="{{ route('admin.school-years.update', $schoolYear) }}">
            @csrf
            @method('PUT')
            <div class="form-grid">
                <div class="field span-2">
                    <label for="name">School year name</label>
                    <input id="name" name="name" value="{{ old('name', $schoolYear->name) }}" required autofocus>
                </div>
                <div class="field">
                    <label for="start_date">Start date <small>(optional)</small></label>
                    <input id="start_date" type="date" name="start_date" value="{{ old('start_date', $schoolYear->start_date?->toDateString()) }}">
                </div>
                <div class="field">
                    <label for="end_date">End date <small>(optional)</small></label>
                    <input id="end_date" type="date" name="end_date" value="{{ old('end_date', $schoolYear->end_date?->toDateString()) }}">
                </div>
            </div>
            <label class="checkbox-row">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $schoolYear->is_active))>
                Active school year
            </label>
            <div class="actions" style="margin-top:0;">
                <button type="submit" class="button">Save changes</button>
                <a class="button secondary" href="{{ route('admin.school-years.index') }}">Cancel</a>
            </div>
        </form>
    </section>
@endsection
