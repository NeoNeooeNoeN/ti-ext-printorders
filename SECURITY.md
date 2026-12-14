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
