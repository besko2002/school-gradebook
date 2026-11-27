@extends('layouts.app')

@section('title', 'Roster import')

@section('content')
    <header class="hero with-action">
        <div>
            <p class="auth-kicker">People</p>
            <h1>Roster import</h1>
            <p>Upload one CSV, review every row, then confirm. Nothing is written until you confirm, and one bad row blocks the whole import.</p>
        </div>
        <div class="actions">
            <a class="button secondary" href="{{ route('admin.roster-import.template') }}">Download CSV template</a>
            <a class="button secondary" href="{{ route('admin.students') }}">Students</a>
        </div>
    </header>

    <section class="section panel" aria-labelledby="upload-roster">
        <div class="section-heading"><h2 id="upload-roster">Upload a roster CSV</h2></div>
        <form class="form" method="POST" action="{{ route('admin.roster-import.preview') }}" enctype="multipart/form-data">
            @csrf
            <div class="field">
                <label for="roster-file">CSV file</label>
                <input id="roster-file" type="file" name="file" accept=".csv,text/csv,text/plain" required>
                <small>UTF-8 CSV, up to 2 MB and 2,000 data rows. The preview is stored so a later confirmation rechecks live accounts and classes.</small>
            </div>
            <div>
                <button type="submit" class="button">Preview roster</button>
            </div>
        </form>
    </section>

    <section class="section panel" aria-labelledby="roster-format">
        <div class="section-heading"><h2 id="roster-format">Required columns</h2></div>
        <p>The header row must contain exactly these five columns, in any order:</p>
        <div class="table-scroll">
            <table>
                <thead><tr><th scope="col">Column</th><th scope="col">Rule</th></tr></thead>
                <tbody>
                    <tr><th scope="row"><code>student_number</code></th><td>Required. Stable school-issued number. Existing numbers must keep their current email.</td></tr>
                    <tr><th scope="row"><code>name</code></th><td>Required. Full name. Existing accounts are never renamed by import.</td></tr>
                    <tr><th scope="row"><code>email</code></th><td>Required and unique. Existing emails must keep their current student number.</td></tr>
                    <tr><th scope="row"><code>class_code</code></th><td>Optional. Must match one existing class code exactly, ignoring case.</td></tr>
                    <tr><th scope="row"><code>enrollment_status</code></th><td>Optional: <code>active</code>, <code>completed</code>, <code>dropped</code>, or blank. Blank keeps an existing status and defaults new enrollments to active.</td></tr>
                </tbody>
            </table>
        </div>
        <p class="muted">Import provisions only missing student accounts. It never edits names, emails, student numbers, passwords, or roles. New accounts stay inactive until their one-time activation link is used.</p>
    </section>

    <section class="section" aria-labelledby="import-history">
        <div class="section-heading">
            <h2 id="import-history">Recent imports</h2>
            <span class="badge">{{ $batches->count() }} shown</span>
        </div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th scope="col">File</th>
                        <th scope="col">Status</th>
                        <th scope="col">Rows</th>
                        <th scope="col">Created</th>
                        <th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($batches as $batch)
                        <tr>
                            <th scope="row">{{ $batch->original_name }}</th>
                            <td>
                                @if ($batch->status === 'committed')
                                    <span class="badge active">Committed</span>
                                @else
                                    <span class="badge pending">Preview only</span>
                                @endif
                            </td>
                            <td class="number">{{ $batch->valid_rows }} ready · {{ $batch->error_rows }} error(s)</td>
                            <td>{{ $batch->created_at->toDayDateTimeString() }}</td>
                            <td><a class="button secondary" href="{{ route('admin.roster-import.show', $batch) }}">Review</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted">No roster imports yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
