@extends('layouts.app')

@section('title', 'Announcements')

@section('content')
    <header class="hero">
        <h1>Announcements</h1>
        <p>Class updates and reminders.</p>
    </header>

    @isset($classrooms)
        <section class="section panel" aria-labelledby="new-announcement">
            <h2 id="new-announcement">Post an announcement</h2>
            @if ($classrooms->isEmpty())
                <p class="muted">You can post once you have a class.</p>
            @else
                <form class="form" method="POST" action="{{ route('teacher.announcements.store') }}">
                    @csrf
                    <div class="field">
                        <label for="announcement-class">Class</label>
                        <select id="announcement-class" name="class_id" required>
                            <option value="">Choose a class</option>
                            @foreach ($classrooms as $classroom)
                                <option value="{{ $classroom->id }}" @selected(old('class_id') == $classroom->id)>
                                    {{ $classroom->name }} · {{ $classroom->code }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="announcement-title">Title</label>
                        <input id="announcement-title" name="title" maxlength="120" value="{{ old('title') }}" required>
                    </div>
                    <div class="field">
                        <label for="announcement-body">Message</label>
                        <textarea id="announcement-body" name="body" rows="4" maxlength="4000" required>{{ old('body') }}</textarea>
                    </div>
                    <div><button class="button" type="submit">Post to class</button></div>
                </form>
            @endif
        </section>
    @endisset

    <section class="section" aria-labelledby="class-updates">
        <h2 id="class-updates">Class updates</h2>
        @forelse ($announcements as $announcement)
            <article class="panel section">
                <h3>{{ $announcement->title }}</h3>
                <p class="muted">
                    {{ $announcement->classroom->name }}
                    · {{ $announcement->author?->name ?? 'School staff' }}
                    · <time datetime="{{ $announcement->created_at->toAtomString() }}">{{ $announcement->created_at->toFormattedDateString() }}</time>
                </p>
                <p class="announcement-body">{{ $announcement->body }}</p>
            </article>
        @empty
            <p class="panel empty">No class announcements yet.</p>
        @endforelse

        {{ $announcements->links('pagination::simple-bootstrap-4') }}
    </section>
@endsection
