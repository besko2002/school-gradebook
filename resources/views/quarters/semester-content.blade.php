<header class="hero">
    <h1>{{ $snapshot['class_name'] }} · Semester report card</h1>
    <p>
        {{ $snapshot['semester_name'] }} · {{ $snapshot['school_year'] }} ·
        Published <time datetime="{{ $publication->published_at->toIso8601String() }}">{{ $publication->published_at->toFormattedDateString() }}</time>
    </p>
</header>

@foreach ($results as $result)
    <section class="panel section">
        <h2>{{ $result['name'] }} · Semester grade: {{ $result['grade'] }}%</h2>
        @if (!empty($result['correction']))
            <p class="muted">Corrected {{ \Illuminate\Support\Carbon::parse($result['correction']['corrected_at'])->toFormattedDateString() }} · revision #{{ $result['correction']['revision'] }}. The original published card is preserved; the correction reason is available to authorized staff only.</p>
        @endif
        <p class="muted">The semester grade is the average of the quarter grades before rounding.</p>
        <div class="table-scroll section">
            <table>
                <thead>
                    <tr><th scope="col">Quarter</th><th scope="col">Published grade</th></tr>
                </thead>
                <tbody>
                    @foreach ($result['quarters'] as $quarter)
                        <tr>
                            <th scope="row">{{ $quarter['quarter_name'] }}</th>
                            <td>
                                {{ $quarter['grade'] }}%
                                @if (!empty($quarter['correction']))
                                    <span class="badge">Corrected</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @foreach ($result['quarters'] as $quarter)
            <details class="section">
                <summary>{{ $quarter['quarter_name'] }} · Calculation breakdown</summary>
                @include('quarters.breakdown', ['result' => $quarter])
            </details>
        @endforeach
    </section>
@endforeach
