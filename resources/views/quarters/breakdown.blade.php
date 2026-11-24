<div class="table-scroll section"><table><thead><tr><th>Category</th><th>Points</th><th>Percentage</th><th>Weight</th><th>Contribution</th></tr></thead><tbody>
@foreach ($result['categories'] as $category)
<tr><th>{{ $category['label'] }}</th><td>{{ $category['earned'] }} / {{ $category['possible'] }}@if ($category['missing']) · {{ $category['missing'] }} ungraded @endif</td><td>{{ \App\Actions\QuarterCalculation::rounded($category['percentage']) }}%</td><td>{{ $category['weight'] }}%</td><td>{{ \App\Actions\QuarterCalculation::rounded($category['contribution']) }}</td></tr>
@endforeach
</tbody></table></div>
@foreach ($result['categories'] as $category)
@if ($category['scores'])<details class="section"><summary>{{ $category['label'] }} · Individual scores</summary><ul class="list">@foreach ($category['scores'] as $item)<li><span>{{ $item['title'] }}</span><strong>{{ $item['score'] ?? 'Ungraded' }} / {{ $item['max_score'] }}</strong></li>@endforeach</ul></details>@endif
@endforeach
