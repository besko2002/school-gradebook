@extends('layouts.app')

@section('title', 'Transfer preview · '.$source->name)

@section('content')
    <header class="hero">
        <a class="back" href="{{ route('admin.classes.show', $source) }}">← {{ $source->name }}</a>
        <h1>{{ $preview['action'] === 'withdraw' ? 'Withdrawal preview' : 'Transfer preview' }}</h1>
        <p>Nothing changes until you confirm. Existing enrollment rows, grades, and published snapshots are preserved.</p>
    </header>

    @if ($preview['reason'])
        <div class="alert error" role="alert"><strong>This cannot be confirmed.</strong> {{ $preview['reason'] }}</div>
    @endif
    @if ($preview['already'])
        <div class="alert info" role="status">No change is needed. The enrollment history already matches the requested outcome.</div>
    @endif
    @foreach ($preview['warnings'] as $warning)
        <div class="alert info" role="status">{{ $warning }}</div>
    @endforeach

    <div class="split">
        <section class="section panel" aria-labelledby="transfer-summary">
            <div class="section-heading"><h2 id="transfer-summary">Requested change</h2></div>
            <dl class="detail-list">
                <div><dt>Student</dt><dd>{{ $preview['student']->name }} · {{ $preview['student']->student_number ?? $preview['student']->email }}</dd></div>
                <div><dt>Action</dt><dd>{{ $preview['action'] === 'withdraw' ? 'Withdraw from current class' : 'Transfer to another class' }}</dd></div>
                <div><dt>Source class</dt><dd>{{ $preview['source']->name }}</dd></div>
                @if ($preview['target'])
                    <div><dt>Destination</dt><dd>{{ $preview['target']->name }} · {{ $preview['target']->code }}</dd></div>
                @endif
                <div><dt>Source enrollment</dt><dd>{{ $preview['source_enrollment'] ? ucfirst($preview['source_enrollment']->status) : 'Never enrolled' }}</dd></div>
                @if ($preview['target'])
                    <div><dt>Destination enrollment</dt><dd>{{ $preview['target_enrollment'] ? ucfirst($preview['target_enrollment']->status) : 'Will be created' }}</dd></div>
                @endif
            </dl>
        </section>

        <section class="section panel" aria-labelledby="preserved-history">
            <div class="section-heading"><h2 id="preserved-history">Preserved history</h2></div>
            <p class="muted">History stays attached to the source class. A transfer ends current membership; it does not move old grades or rewrite published cards.</p>
            <dl class="detail-list">
                <div><dt>Published quarter results</dt><dd class="number">{{ $preview['preserved']['quarter_publications'] }}</dd></div>
                <div><dt>Published semester cards</dt><dd class="number">{{ $preview['preserved']['semester_publications'] }}</dd></div>
            </dl>
        </section>
    </div>

    @if ($preview['ok'] && !$preview['already'])
        <form class="section" method="POST" action="{{ route('admin.classes.transfer', $source) }}">
            @csrf
            <input type="hidden" name="student_id" value="{{ $preview['student']->id }}">
            <input type="hidden" name="action" value="{{ $preview['action'] }}">
            @if ($preview['target'])
                <input type="hidden" name="destination_class_id" value="{{ $preview['target']->id }}">
            @endif
            <button class="button">{{ $preview['action'] === 'withdraw' ? 'Confirm withdrawal' : 'Confirm transfer' }}</button>
            <a class="button secondary" href="{{ route('admin.classes.show', $source) }}">Cancel</a>
        </form>
    @else
        <div class="section actions">
            <a class="button secondary" href="{{ route('admin.classes.show', $source) }}">Back to class</a>
        </div>
    @endif
@endsection
