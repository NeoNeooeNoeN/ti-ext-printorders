# Security Policy

## Supported versions

PrintOrders is currently alpha software.

No production security guarantees are provided.

## Reporting vulnerabilities

Please use GitHub private vulnerability reporting if available.

Do not include customer information, credentials,
database exports or real order receipts in public issues.

## Deployment recommendations

- Keep network printers on a trusted local network.
- Never expose TCP port 9100 to the public internet.
- Use the virtual printer for development only.
- Review order status IDs before enabling automation.
- Protect stored receipts and application logs.
- Do not commit credentials or environment files.

Successful TCP transmission does not guarantee
that a physical receipt has been printed.

## Print recovery and operational safety

- Review uncertain transmissions on the resolve page before reprinting.
- Uncertain jobs are never reset to pending; resolution records who decided.
- Grant the Reprint and ResolveJobs permissions only to staff at the printer.
- Monitor pending jobs during printer outages.
- Check for missed orders independently of the print queue.
- Back up the database before installing schema upgrades.
- Use only trusted printer IPv4 addresses.
- Keep automatic printing disabled until configuration is verified.

PrintOrders is not a guaranteed delivery or fiscal receipt system.
