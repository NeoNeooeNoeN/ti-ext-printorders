@php
    $tz = setting('timezone') ?: config('app.timezone');
    $fmt = fn($value) => $value ? \Carbon\Carbon::parse($value, config('app.timezone'))->setTimezone($tz)->format('d.m.Y H:i:s') : '–';
    $badge = [
        'pending' => 'text-bg-secondary',
        'claimed' => 'text-bg-info',
        'sent' => 'text-bg-success',
        'uncertain' => 'text-bg-warning',
        'failed' => 'text-bg-danger',
        'skipped' => 'text-bg-light',
    ];
@endphp

<div class="d-flex px-3 py-3 align-items-center">
    <h4 class="page-title mb-0 lh-base">
        <span>{{ Template::getHeading() }}</span>
    </h4>
    <a href="{{ $queueUrl }}" class="btn btn-sm btn-outline-secondary ms-3">&laquo; Print queue</a>
</div>

<div class="row-fluid">
    <div class="card shadow-sm mx-3 mb-3">
        {!! form_open(current_url(), ['id' => 'printorders-reprint-form', 'role' => 'form', 'method' => 'POST']) !!}
        <div class="card-body">
            @if ($orderId <= 0)
                <p class="text-muted mb-0">Open this page from the print queue, or add <code>?order=ID</code> to the address.</p>
            @elseif (!$order)
                <p class="text-danger mb-0">Order #{{ $orderId }} does not exist.</p>
            @else
                <h5 class="card-title">
                    <a href="{{ admin_url('orders/edit/'.$order->order_id) }}">Order #{{ $order->order_id }}</a>
                </h5>
                <p class="mb-1">
                    {{ $order->order_date ? \Carbon\Carbon::parse($order->order_date)->format('d.m.Y') : '' }}
                    {{ $order->order_time ? substr((string)$order->order_time, 0, 5) : '' }}
                    &middot; {{ $order->order_type }}
                    &middot; {{ $order->total_items }} item(s)
                    @if ($order->status) &middot; {{ $order->status->status_name }} @endif
                </p>

                @if ($blocker)
                    <p class="text-danger mb-0"><i class="fa fa-ban"></i>&nbsp; No reprint: {{ $blocker }}</p>
                @else
                    <p class="text-muted">
                        A new manual print job is queued. The worker prints it as soon as it runs.
                        The order status is <strong>not</strong> changed by a manual reprint.
                    </p>
                    <input type="hidden" name="order_id" value="{{ $order->order_id }}">
                    <button
                        type="button"
                        class="btn btn-primary"
                        data-request="onReprint"
                        data-request-confirm="Queue a reprint of the receipt for order #{{ $order->order_id }}?"
                    ><i class="fa fa-print"></i>&nbsp;&nbsp;Reprint receipt</button>
                @endif
            @endif
        </div>
        {!! form_close() !!}
    </div>

    @if ($history)
    <div class="card shadow-sm mx-3">
        <div class="card-header">Previous print jobs for this order</div>
        <div class="table-responsive">
            <table class="table table-sm mb-0 align-middle">
                <thead><tr><th>#</th><th>State</th><th class="text-end">Attempts</th><th>Created</th><th>Printed</th><th>Error</th></tr></thead>
                <tbody>
                @foreach ($history as $job)
                    <tr>
                        <td>{{ $job->id }} @if (str_starts_with((string)$job->dedup, 'manual-'))<span class="badge text-bg-light">manual</span>@endif</td>
                        <td><span class="badge {{ $badge[$job->state] ?? 'text-bg-secondary' }}">{{ $job->state }}</span></td>
                        <td class="text-end">{{ $job->attempts }}</td>
                        <td class="small">{{ $fmt($job->created_at) }}</td>
                        <td class="small">{{ $fmt($job->printed_at) }}</td>
                        <td class="small text-break">{{ $job->error ? \Illuminate\Support\Str::limit($job->error, 120) : '–' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>
