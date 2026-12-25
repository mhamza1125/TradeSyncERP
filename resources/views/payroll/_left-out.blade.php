@if($not->isNotEmpty())
<div class="card"><div class="card-header"><h5 class="card-title">Left out</h5></div><div class="card-body"><ul class="mb-0">
    @foreach($not as $c)<li><a href="{{ route('masters.employees.show', $c['employee']) }}">{{ $c['employee']->employee_name }}</a>: {{ $c['problem'] }}</li>@endforeach
</ul></div></div>
@endif
