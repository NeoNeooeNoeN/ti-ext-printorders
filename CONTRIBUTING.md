# Contributing

Contributions to PrintOrders are welcome.

Please:

- Use synthetic test orders.
- Never include real customer information.
- Document changes and known limitations.
- Test PHP syntax before submitting changes.
- Keep printer communication independent of cloud services.
- Avoid modifying TastyIgniter core files.

Bug reports should include the TastyIgniter version,
PHP version and relevant anonymized error messages.

## Reliability testing

Changes to queue processing should be tested for:

- Concurrent job claiming
- Printer connection failures and retry backoff
- Interrupted transmissions and duplicate prevention
- Cancellation before transmission
- Fresh installation and schema upgrades
- Manual reprints without automatic status changes
- Invalid configuration values

Use an isolated database and a virtual printer.
Document which tests were actually performed and distinguish
virtual printer tests from physical hardware verification.
