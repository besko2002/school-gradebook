<header class="hero"><h1>{{ $snapshot['class_name'] }} · Semester report card</h1><p>{{ $snapshot['semester_name'] }} · {{ $snapshot['school_year'] }} · Published {{ $publication->published_at->toIso8601String() }} by user #{{ $publication->published_by }}</p><span class="badge published">Published semester</span></header>
<section class="panel section"><h2>Averaging policy</h2><p>{{ $snapshot['policy']['semester'] }} {{ $snapshot['policy']['precision'] }}</p><p>This subject's semester card is separate from historical unassigned grades. No quiz points are transferred automatically.</p></section>
@foreach ($results as $result)
<section class="panel section"><h2>{{ $result['name'] }} · Semester grade: {{ $result['grade'] }}%</h2>
<div class="table-scroll section"><table><thead><tr><th>Quarter</th><th>Published grade</th><th>Averaging input (unrounded)</th></tr></thead><tbody>@foreach ($result['quarters'] as $quarter)<tr><th>{{ $quarter['quarter_name'] }}</th><td>{{ $quarter['grade'] }}%</td><td>{{ $quarter['unrounded'] }}</td></tr>@endforeach</tbody></table></div>
@foreach ($result['quarters'] as $quarter)<details class="section"><summary>{{ $quarter['quarter_name'] }} · Calculation breakdown</summary>@include('quarters.breakdown', ['result' => $quarter])</details>@endforeach
</section>
@endforeach
