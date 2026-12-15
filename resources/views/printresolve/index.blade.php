@php
    $tz = setting('timezone') ?: config('app.timezone');
    $fmt = fn($value) => $value ? \Carbon\Carbon::parse($value, config('app.timezone'))->setTimezone($tz)->format('d.m.Y H:i:s') : '–';
@endphp

<div class="d-flex px-3 py-3 align-items-center">
    <h4 class="page-title mb-0 lh-base">
        <span>{{ Template::getHeading() }}</span>
    </h4>
    <a href="{{ $queueUrl }}" class="btn btn-sm btn-outline-secondary ms-3">&laquo; Uncertain jobs</a>
</div>

<div class="row-fluid">
    <div class="card shadow-sm mx-3 mb-3">
        {!! form_open(current_url(), ['id' => 'printorders-resolve-form', 'role' => 'form', 'method' => 'POST']) !!}
        <div class="card-body">
            @if ($jobId <= 0)
                <p class="text-muted mb-0">Open this page from the print queue, or add <code>?job=ID</code> to the address.</p>
            @elseif (!$job)
                <p class="text-danger mb-0">Print job #{{ $jobId }} does not exist.</p>
            @else
                <h5 class="card-title">
                    Job #{{ $job->id }}
                    @if (str_starts_with((string)$job->dedup, 'manual-'))<span class="badge text-bg-light">manual</span>@endif
                    <span class="badge {{ $job->state === 'uncertain' ? 'text-bg-warning' : 'text-bg-secondary' }}">{{ $job->state }}</span>
                </h5>
                <p class="mb-1">
                    Order:
                    @if ($job->order_date !== null)
                        <a href="{{ admin_url('orders/edit/'.$job->order_id) }}">#{{ $job->order_id }}</a>
                        &middot; {{ \Carbon\Carbon::parse($job->order_date)->format('d.m.Y') }}
                        {{ $job->order_time ? substr((string)$job->order_time, 0, 5) : '' }}
                        &middot; {{ $job->order_type }}
                        @if ($job->status_name) &middot; {{ $job->status_name }} @endif
                    @else
                        #{{ $job->order_id }} (order no longer exists)
                    @endif
                </p>
                <p class="mb-1 small text-muted">
                    Attempts {{ $job->attempts }} &middot; last change {{ $fmt($job->updated_at) }}
                    @if ($job->error) &middot; {{ $job->error }} @endif
                    @if ($job->resolved_at ?? null) &middot; resolved {{ $fmt($job->resolved_at) }} by user #{{ $job->resolved_by }} @endif
                </p>

                @if ($blocker)
                    <p class="text-danger mb-0 mt-3"><i class="fa fa-ban"></i>&nbsp; {{ $blocker }}</p>
                @else
                    <div class="alert alert-warning mt-3">
                        The transmission to the printer may have started, but the result is unknown.
                        <strong>Look at the printer</strong>: is the receipt for this order on paper?
                    </div>
                    <input type="hidden" name="job_id" value="{{ $job->id }}">
                    <button type="button" class="btn btn-success me-2"
                        data-request="onMarkPrinted"
                        data-request-confirm="The receipt for order #{{ $job->order_id }} IS on paper. Mark job #{{ $job->id }} as printed?"
                    ><i class="fa fa-check"></i>&nbsp;&nbsp;Receipt was printed</button>
                    <button type="button" class="btn btn-outline-danger"
                        data-request="onMarkNotPrinted"
                        data-request-confirm="NOTHING came out for order #{{ $job->order_id }}. Mark job #{{ $job->id }} as not printed? A reprint becomes possible afterwards."
                    ><i class="fa fa-times"></i>&nbsp;&nbsp;Nothing was printed</button>
                    <p class="small text-muted mt-3 mb-0">
                        "Printed" closes the job like a normal success
                        @if (str_starts_with((string)$job->dedup, 'auto-'))
                            and schedules the automatic status update, if enabled.
                        @else
                            without a status update (manual job).
                        @endif
                        "Nothing was printed" marks the job as failed; nothing is reprinted automatically.
                    </p>
                @endif
            @endif
        </div>
        {!! form_close() !!}
    </div>
</div>
