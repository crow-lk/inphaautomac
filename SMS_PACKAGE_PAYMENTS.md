# SMS packages and CrowDesk

Inpha Automac uses the same CrowDesk SMS package catalog, PayHere payment links, purchase confirmation, manual credit sync, and SMS credit ledger as CrowAutomobile.

1. Run `php artisan migrate` to create the purchase, message, CrowDesk settings, and notification tables.
2. In CrowDesk, create a dedicated SMS API Client for Inpha Automac with its approved sender ID. Copy its client token, and configure the matching purchase token on both systems.
3. Open **Company Settings > CrowDesk SMS Settings** in Inpha Automac. Set the CrowDesk API URL ending in `/api/v1`, SMS API client token, purchase API token, sender ID, and SMS driver. Secrets are encrypted in the database. The equivalent environment fallbacks are `CROWDESK_API_URL`, `CROWDESK_API_TOKEN`, `CROWDESK_PURCHASE_TOKEN`, `CROWDESK_SMS_SEND_ENDPOINT`, `CROWDESK_SMS_SENDER_ID`, and `CROWDESK_SMS_DRIVER`.
4. Set `PAYHERE_MODE=link` for CrowDesk payment links. `PAYHERE_MODE=simulate` is for local testing only and does not record a real purchase in CrowDesk.
5. Run the Laravel queue worker and `php artisan schedule:run` every minute. Scheduled jobs confirm pending link purchases, import manual activations, retry purchase notifications, and expire packages.

Invoice and payment messages now reserve package credits and send through the CrowDesk client. When no active credits remain, those SMS calls fail and are logged; the Filament banner links to **SMS Packages** for renewal.
