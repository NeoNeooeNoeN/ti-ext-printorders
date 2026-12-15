# Changelog

## 0.6.0-alpha - 2026-12-15

### Added

- Native admin settings page (Settings > PrintOrders) with strict validation; config.php stays the fallback
- Five permissions: ManageSettings, ViewQueue, TestPrint, Reprint, ResolveJobs
- Tools > PrintOrders: send a test receipt to the saved printer, independent of the automatic switch
- Tools > Print queue: read-only list with counts per state, state filter and order links
- Reprint receipt page: queues one manual print job after explicit confirmation
- Resolve print job page: mark an uncertain job as printed or not printed, never reset to pending
- Additive columns resolved_at and resolved_by (run `printorders:manage install` after upgrading)
- CLI reprint applies the same rules as the admin page

### Changed

- Handlers are POST-only, re-check the permission server-side and are rate-limited per user
- Times in the admin pages are shown in the TastyIgniter timezone setting

### Tested

- Isolated Docker DEV environment, TastyIgniter 4.6.2, Cart 4.9.0, PHP 8.3, virtual TCP printer
- Tinker check suites: settings 177, test receipt 11, queue 12, reprint 14, resolve 20
- Browser checks for every page with a restricted staff account: permission denied/granted,
  menu entries, confirm dialogs, flash messages, GET on handler URLs blocked (403)
- Not tested: physical printer, full checkout → worker → status flow after these changes

## 0.5.0-alpha - 2026-12-14

### Added

- Progressive retry backoff: 10, 30, 60, 120 and 300 seconds
- Atomic print job claims with unique ownership tokens
- Recovery of stale claims after 120 seconds
- Manual review state for interrupted transmissions
- Configurable TCP printer port
- Strict boolean configuration validation
- IPv4 address and order status validation
- Configuration check command
- Additive database schema upgrades
- Final order validation before receipt transmission
- Independent retry handling for automatic status updates

### Improved

- Duplicate print protection
- Concurrent worker safety
- Cancellation handling
- Recovery after printer connection failures
- Automatic status update consistency
- CLI error diagnostics
- Virtual printer safeguards

### Tested

- Fresh installation and database schema upgrades
- Automatic collection order printing
- Manual receipt reprinting
- Printer outage and recovery
- Concurrent job claiming
- Interrupted transmission recovery
- Invalid configuration handling
- Cancellation before transmission
- Delayed automatic order status updates

### Known limitations

- Physical printer compatibility remains unverified.
- Successful TCP transmission does not confirm physical printing.
- Uncertain transmissions require manual review.
- Missed order events are not automatically reconciled.
- Cancellation after the final validation remains possible.
- The worker exception path for late cancellation has not
  been directly integration-tested.
- Automatic status notification side effects during transaction
  failures require further testing.
- Receipts currently use German labels and EUR.
- No administration interface is available yet.
- Not recommended for production use.

## 0.4.0-alpha - 2026-12-14

- Initial public development snapshot
- Automatic collection order detection
- Dedicated Docker print worker
- ESC/POS network printing
- Database-backed print queue
- Manual receipt reprinting
- Automatic delayed order status updates
- Item prices and menu option charges
- Formatted 80 mm receipts
- Virtual printer for development

Known limitations:

- Retry and recovery handling is incomplete
- Installation migrations are incomplete
- No administration interface yet
- Physical printer testing is pending
