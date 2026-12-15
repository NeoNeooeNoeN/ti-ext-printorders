@php
    $badge = [
        'pending' => 'text-bg-secondary',
        'claimed' => 'text-bg-info',
        'sent' => 'text-bg-success',
        'uncertain' => 'text-bg-warning',
        'failed' => 'text-bg-danger',
        'skipped' => 'text-bg-light',
    ];
    // Stored in the application timezone (usually UTC), shown in the restaurant's timezone.
    $tz = setting('timezone') ?: config('app.timezone');
    $fmt = fn($value) => $value ? \Carbon\Carbon::parse($value, config('app.timezone'))->setTimezone($tz)->format('d.m.Y H:i:s') : '–';
@endphp

<div class="d-flex px-3 py-3">
    <h4 class="page-title mb-0 lh-base">
        <span>{{ Template::getHeading() }}</span>
    </h4>
</div>

<div class="row-fluid">
    <div class="card shadow-sm mx-3 mb-3">
        <div class="card-body">
            @if (!$installed)
                <p class="text-danger mb-0">
                    The print queue table does not exist yet. Run
                    <code>php artisan printorders:manage install</code>.
                </p>
            @else
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <a href="{{ admin_url('printorders/networkprinting/print_queue') }}"
                       class="btn btn-sm {{ $state === '' ? 'btn-primary' : 'btn-outline-secondary' }}">
                        All <span class="badge text-bg-light ms-1">{{ array_sum($summary) }}</span>
                    </a>
                    @foreach ($states as $s)
                        <a href="{{ admin_url('printorders/networkprinting/print_queue?state='.$s) }}"
                           class="btn btn-sm {{ $state === $s ? 'btn-primary' : 'btn-outline-secondary' }}">
                            {{ ucfirst($s) }} <span class="badge {{ $badge[$s] }} ms-1">{{ $summary[$s] }}</span>
                        </a>
                    @endforeach
                </div>
                @if ($summary['uncertain'] > 0)
                    <p class="text-warning mt-3 mb-0">
                        {{ $summary['uncertain'] }} job(s) are in state <strong>uncertain</strong>:
                        the transmission may have started. Check the printer before reprinting.
                    </p>
                @endif
            @endif
        </div>
    </div>

    @if ($installed)
    <div class="card shadow-sm mx-3">
        <div class="table-responsive">
            <table class="table table-hover table-sm mb-0 align-middle">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Order</th>
                        <th>State</th>
                        <th class="text-end">Attempts</th>
                        <th>Created</th>
                        <th>Next attempt</th>
                        <th>Printed</th>
                        <th>Status update</th>
                        <th>Error</th>
                        @if ($canReprint || $canResolve)<th></th>@endif
                    </tr>
                </thead>
                <tbody>
                @forelse ($jobs as $job)
                    <tr>
                        <td>
                            {{ $job->id }}
                            @if (\PrintOrders\NetworkPrinting\Queue::isManual($job))
                                <span class="badge text-bg-light" title="Manual reprint">manual</span>
                            @endif
                        </td>
                        <td>
                            @if ($job->order_date !== null)
                                <a href="{{ admin_url('orders/edit/'.$job->order_id) }}">#{{ $job->order_id }}</a>
                                <div class="small text-muted">
                                    {{ \Carbon\Carbon::parse($job->order_date)->format('d.m.Y') }}
                                    {{ $job->order_time ? substr((string)$job->order_time, 0, 5) : '' }}
                                    &middot; {{ $job->order_type }}
                                    @if ($job->status_name) &middot; {{ $job->status_name }} @endif
                                </div>
                            @else
                                #{{ $job->order_id }}
                                <div class="small text-muted">order no longer exists</div>
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $badge[$job->state] ?? 'text-bg-secondary' }}">{{ $job->state }}</span>
                            @if ($job->resolved_at ?? null)
                                <span class="badge text-bg-light" title="Resolved manually {{ $fmt($job->resolved_at) }} by user #{{ $job->resolved_by }}">resolved</span>
                            @endif
                        </td>
                        <td class="text-end">{{ $job->attempts }}</td>
                        <td class="small">{{ $fmt($job->created_at) }}</td>
                        <td class="small">
                            @if ($job->state === 'pending') {{ $fmt($job->next_attempt_at) }}
                            @elseif ($job->state === 'claimed') claimed {{ $fmt($job->claimed_at) }}
                            @else – @endif
                        </td>
                        <td class="small">{{ $fmt($job->printed_at) }}</td>
                        <td class="small">
                            @if ($job->status_done_at) done {{ $fmt($job->status_done_at) }}
                            @elseif ($job->status_due_at) due {{ $fmt($job->status_due_at) }}
                                @if ($job->status_attempts > 0) ({{ $job->status_attempts }} tries) @endif
                            @else – @endif
                        </td>
                        <td class="small text-break" style="max-width: 24rem;">
                            @if ($job->error)
                                <span title="{{ $job->error }}">{{ \Illuminate\Support\Str::limit($job->error, 120) }}</span>
                            @else – @endif
                        </td>
                        @if ($canReprint || $canResolve)
                            <td class="text-end text-nowrap">
                                @if ($canResolve && $job->state === 'uncertain')
                                    <a class="btn btn-sm btn-warning" href="{{ $resolveUrl($job->id) }}" title="Resolve job #{{ $job->id }}"><i class="fa fa-question"></i> Resolve</a>
                                @endif
                                @if ($canReprint && $job->order_date !== null && $job->state !== 'uncertain')
                                    <a class="btn btn-sm btn-outline-secondary" href="{{ $reprintUrl($job->order_id) }}" title="Reprint receipt for order #{{ $job->order_id }}"><i class="fa fa-print"></i></a>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ ($canReprint || $canResolve) ? 10 : 9 }}" class="text-center text-muted py-4">No print jobs{{ $state !== '' ? ' in state '.$state : '' }}.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($pages > 1)
            <div class="card-footer d-flex justify-content-between align-items-center">
                <span class="text-muted small">{{ $total }} job(s), page {{ $page }} of {{ $pages }}</span>
                <div>
                    @if ($page > 1)
                        <a class="btn btn-sm btn-outline-secondary" href="{{ $pageUrl($page - 1) }}">&laquo; Newer</a>
                    @endif
                    @if ($page < $pages)
                        <a class="btn btn-sm btn-outline-secondary" href="{{ $pageUrl($page + 1) }}">Older &raquo;</a>
                    @endif
                </div>
            </div>
        @endif
    </div>
    @endif
</div>
