<article class="transcript-sheet panel">
    <header class="transcript-header">
        <div>
            <p class="auth-kicker">Official Academic Transcript</p>
            <h1>{{ $transcript['student']['name'] }}</h1>
            <p class="muted">
                Student number: <strong class="number">{{ $transcript['student']['student_number'] ?? '—' }}</strong>
                · Term: <strong>{{ $transcript['term']['semester_name'] }}</strong>
                @if ($transcript['term']['school_year_name'])
                    ({{ $transcript['term']['school_year_name'] }})
                @endif
            </p>
        </div>
        <div class="transcript-actions no-print">
            <button type="button" class="button" onclick="window.print()">Print transcript</button>
        </div>
    </header>

    <section class="stat-grid transcript-metrics" aria-label="Term standing">
        <div class="stat-card">
            <span class="stat-value number">{{ $transcript['standing']['gpa'] ?? '—' }}</span>
            <span class="stat-label">Weighted GPA (4.0)</span>
        </div>
        <div class="stat-card">
            <span class="stat-value number">{{ $transcript['standing']['average_percentage'] !== null ? $transcript['standing']['average_percentage'].'%' : '—' }}</span>
            <span class="stat-label">Weighted average</span>
        </div>
        <div class="stat-card">
            <span class="stat-value number">{{ $transcript['standing']['total_credits'] }}</span>
            <span class="stat-label">Credits earned</span>
        </div>
        <div class="stat-card">
            <span class="stat-value">{{ $transcript['standing']['standing'] }}</span>
            <span class="stat-label">Academic standing</span>
        </div>
    </section>

    <section class="section" aria-labelledby="transcript-courses">
        <div class="section-heading">
            <h2 id="transcript-courses">Published course record</h2>
            <span class="badge published">{{ count($transcript['courses']) }} course(s)</span>
        </div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Code</th>
                        <th scope="col">Course</th>
                        <th scope="col">Credits</th>
                        <th scope="col">Percentage</th>
                        <th scope="col">Letter</th>
                        <th scope="col">GPA pts</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($transcript['courses'] as $course)
                        <tr>
                            <td class="number">{{ $course['class_code'] }}</td>
                            <th scope="row">
                                {{ $course['class_name'] }}
                                @if ($course['corrected'])
                                    <span class="badge">Corrected rev #{{ $course['revision_number'] }}</span>
                                @endif
                            </th>
                            <td class="number">{{ $course['credit_hours'] }}</td>
                            <td class="number">{{ $course['grade'] }}%</td>
                            <td><strong>{{ $course['letter'] }}</strong></td>
                            <td class="number">{{ $course['gpa_points'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="section" aria-labelledby="transcript-attendance">
        <div class="section-heading"><h2 id="transcript-attendance">Term attendance summary</h2></div>
        @if ($transcript['attendance']['total'] > 0)
            <p class="number">
                Attendance rate: <strong>{{ $transcript['attendance']['attendance_rate'] }}%</strong>
                · Present: {{ $transcript['attendance']['present'] }}
                · Late: {{ $transcript['attendance']['late'] }}
                · Excused: {{ $transcript['attendance']['excused'] }}
                · Unexcused absent: {{ $transcript['attendance']['absent'] }}
                ({{ $transcript['attendance']['total'] }} sessions)
            </p>
        @else
            <p class="muted">No attendance sessions recorded for this term.</p>
        @endif
    </section>

    <footer class="transcript-verification">
        <div>
            <p class="auth-kicker">Cryptographic verification</p>
            <p>
                Verification code: <strong class="number" id="transcript-verification-code">{{ $transcript['verification']['code'] }}</strong><br>
                Verify online: <a href="{{ $transcript['verification']['url'] }}">{{ $transcript['verification']['url'] }}</a>
            </p>
            <p class="muted" style="word-break:break-all;font-size:.82rem;">
                SHA-256 Proof: <code class="number">{{ $transcript['verification']['digest'] }}</code><br>
                Issued: <time datetime="{{ $transcript['verification']['issued_at'] }}">{{ \Illuminate\Support\Carbon::parse($transcript['verification']['issued_at'])->toDayDateTimeString() }}</time>
            </p>
        </div>
    </footer>
</article>
