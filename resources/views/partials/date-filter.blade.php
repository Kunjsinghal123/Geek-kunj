<form method="GET" action="{{ $action }}" class="d-flex flex-wrap align-items-center gap-2">
    @if(!empty($search))
        <input type="hidden" name="q" value="{{ $search }}">
    @endif
    @if(!empty($sort))
        <input type="hidden" name="sort" value="{{ $sort }}">
    @endif
    @if(!empty($dir))
        <input type="hidden" name="dir" value="{{ $dir }}">
    @endif
    <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="Date range">
        @foreach(['7d' => '7D', '28d' => '28D', '30d' => '30D', '3m' => '90D', '6m' => '6M', '12m' => '12M'] as $key => $label)
            <button type="submit" name="range" value="{{ $key }}"
                class="btn {{ ($range ?? '28d') === $key ? 'btn-primary' : 'btn-outline-primary' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>
    <div class="d-flex align-items-center gap-1">
        <input type="date" name="start_date" value="{{ $startDate }}" max="{{ now()->subDay()->format('Y-m-d') }}" class="form-control form-control-sm" style="width: 132px;">
        <span class="text-muted fs-12">to</span>
        <input type="date" name="end_date" value="{{ $endDate }}" max="{{ now()->subDay()->format('Y-m-d') }}" class="form-control form-control-sm" style="width: 132px;">
        <button type="submit" name="range" value="custom" class="btn btn-sm {{ ($range ?? '') === 'custom' ? 'btn-primary' : 'btn-light border' }}">Apply</button>
    </div>
</form>
