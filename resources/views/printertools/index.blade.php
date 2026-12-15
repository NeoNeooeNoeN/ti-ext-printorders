<div class="d-flex px-3 py-3">
    <h4 class="page-title mb-0 lh-base">
        <span>{{ Template::getHeading() }}</span>
    </h4>
</div>
<div class="row-fluid">
    <div class="card shadow-sm mx-3">
        {!! form_open(current_url(),
            [
                'id'     => 'printorders-tools-form',
                'role'   => 'form',
                'method' => 'POST',
            ]
        ) !!}

        <div class="card-body">
            <h5 class="card-title">Test receipt</h5>

            @if ($configValid)
                <p class="mb-1">
                    Printer: <strong>{{ $printerHost }}:{{ $printerPort }}</strong>
                    (saved settings)
                </p>
            @else
                <p class="text-danger mb-1">
                    The printer configuration is incomplete or invalid.
                    Save a valid printer address and port in the PrintOrders settings first.
                </p>
            @endif

            <p class="text-muted">
                Automatic printing:
                @if ($automaticPrinting === true)
                    enabled
                @elseif ($automaticPrinting === false)
                    disabled
                @else
                    unknown
                @endif
                &middot; The test receipt works independently of this switch.
                It creates no print job and changes no order.
            </p>

            <button
                type="button"
                class="btn btn-primary"
                data-request="onTestPrint"
                data-request-confirm="Send a test receipt to the printer?"
                @disabled(!$configValid)
            ><i class="fa fa-print"></i>&nbsp;&nbsp;Send test receipt</button>
        </div>

        {!! form_close() !!}
    </div>
</div>
