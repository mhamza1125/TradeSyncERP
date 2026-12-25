@if($year->isClosed())
    @can('fiscal-periods.reopen')<button type="button" class="btn btn-sm btn-outline-danger" data-reason-action="{{ route('fiscal-years.reopen', $year) }}" data-reason-title="Reopen {{ $year->name }}" data-reason-help="The closing entry is reversed and the last month is unlocked. The reason is kept and logged.">Reopen year</button>@endcan
@elseif($year->periods->every->isLocked())
    @can('fiscal-years.close')<form method="POST" action="{{ route('fiscal-years.close', $year) }}" data-once data-confirm="Close {{ $year->name }}? Its profit moves to retained earnings.">@csrf<button class="btn btn-sm btn-primary">Close year</button></form>@endcan
@endif
