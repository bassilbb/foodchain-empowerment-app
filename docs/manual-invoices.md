# Manual Invoices (Offline Orders)

Manual invoices record orders taken **outside** the marketplace — phone,
WhatsApp, walk-in, email or direct arrangements. They are deliberately separate
from `marketplace_orders`: generating an invoice never creates a marketplace
order, never changes a catalogue price and never deducts stock. Manual invoice
revenue is surfaced in its own report so it cannot be double-counted with
marketplace sales.

## Routes and navigation

| Area | Route |
| --- | --- |
| Dashboard | `/admin/manual-invoices` |
| Create | `/admin/manual-invoices/create` |
| Invoice detail | `/admin/manual-invoices/{id}` |
| PDF / print | `…/pdf`, `…/print` |
| Reports | `/admin/manual-invoice-reports` |
| Customer view | `/invoices/{signed-token}` (signed, 30-day expiry) |

The admin sidebar groups these under **Sales & Invoicing → Manual Invoices**
and **Manual Invoice Reports**.

## Permissions

Permissions are role-based (`admin_role_permissions`) and enforced inside the
controllers, so the module sits outside the marketplace's
`role:super_admin,inventory_manager` route group.

| Slug | Allows |
| --- | --- |
| `manual_invoice_view` | Dashboard, invoice detail, PDF/print, reports |
| `manual_invoice_create` | Create and duplicate invoices |
| `manual_invoice_edit` | Edit invoice; **also required** for price overrides, line discounts and invoice-level discounts |
| `manual_invoice_delete` | Soft-delete an invoice with no payments |
| `manual_invoice_send` | Email / WhatsApp / secure-link delivery |
| `manual_invoice_record_payment` | Record and reverse payments |
| `manual_invoice_cancel` | Cancel (void) an invoice with an audit reason |

`super_admin` implicitly has all permissions through `AdminUser::hasPermission()`.
The default `sales_officer` role receives **view, create, send, record_payment**
only. Grant `manual_invoice_edit` per role/user if an officer must override
prices or apply discounts; delete and cancel remain administrative controls.

Permissions are seeded by `AdminPermissionSeeder` (idempotent, safe to re-run).

## Creating an invoice

1. Pick an existing customer from the searchable dropdown — contact, address,
   city and state are prefilled — or leave it blank and type a new customer.
   New offline customers get a unique `offline+<digits>@manual.foodchain.local`
   email, are marked inactive and need no marketplace account. An existing
   phone/email is reused rather than duplicated.
2. Add catalogue products by name/SKU/barcode. Name, image, SKU, unit and the
   customer price (the catalogue `selling_price` with the service charge
   already embedded) are snapshotted onto the invoice line, so later price or
   catalogue changes never rewrite an issued invoice. Inactive/unavailable
   products are clearly labelled but can still be invoiced. A line may also be
   typed in manually when the item is not in the catalogue; the entered price
   is treated as the pre-charge base price.
3. Set quantity and, if permitted, unit price and line discount. The line total
   is `(customer_unit_price × quantity) − discount`.
4. Choose a delivery fee and an optional fixed or percentage discount.
   Percentage discounts are based on the product subtotal only.
5. Review the live summary, then **Generate Invoice**.

### Money rules

The service charge follows the same rule as the marketplace: it is calculated
from the **original price of one product**, never from the subtotal, and is
added to the price the customer pays. It is embedded in the unit price and is
never printed as a separate line or total row.

```
charge per unit     = round(original_unit_price × rate%, 2)
customer unit price = original_selling_price + charge per unit
line total          = (customer unit price × quantity) − line discount
subtotal            = Σ line total
grand total         = subtotal + delivery fee − invoice discount
balance             = grand total − amount paid
```

Rates are `0%` below `₦500`, `5%` from `₦500` to below `₦50,000`, and `3%` at or
above `₦50,000`, configurable in **Settings → Product Service Charge**. For
manual lines the operator's entered price is the pre-charge base. The charge is
never applied to delivery fees or compounded by later imports: the original
price is stored in `manual_invoice_items.meta.service_charge`, and the legacy
`service_charge_type`/`value`/`amount` header columns are kept at zero for
schema compatibility only.

All amounts use `decimal(14,2)` columns and are recalculated server-side in
`ManualInvoiceService::prepare()`; client totals are only a preview. Discounts
are capped so a grand total cannot go negative. Invoice numbers come from a
`manual_invoice_sequences` row updated with `lockForUpdate()` inside a
transaction, formatted `FCM-INV-<year>-000001`.

## Invoice documents and signature

`ManualInvoicePdfService` renders A4 portraits with DejaVu Sans (for ₦). It
includes the company block, invoice meta, Bill To, line items, the payment
summary, the active bank account(s) from `BankAccount::getAllActive()`, terms,
payment history and the footer.

Branding and contact details are centralised in `App\Support\InvoiceBranding`:

- The PDF inlines the logo as a data URI (dompdf cannot fetch app URLs). The
  customer page and admin preview use `InvoiceBranding::logoUrl()`.
- The configured `site_logo` is used when it is a genuine custom upload. When it
  is byte-identical to the bundled white-on-transparent `FCCEILOGO.png`, the
  dark `FCCEILOGOr.png` is substituted so the logo stays visible on white paper.
- Phone and email are labelled lines in the company block. `company_phone` /
  `company_email` take precedence, but empty or `NULL` rows no longer suppress
  the seeded `contact_phone` / `contact_email` values. A fallback is printed if
  neither is configured.

Every generated document — downloadable PDF, print view, customer HTML page and
admin detail preview — carries the authorised signature and the invoice date in
the signature block at the bottom. The signature artwork and printed date sit
above the two ruled lines. The `Authorised signature` and `Date` labels print
**below** their respective lines. The PDF uses a dedicated spacer column between
the two cells, so the underlines read as
`__________________    __________________` rather than one continuous rule:

- Signature asset: `resources/images/manual-invoice-signature.png`.
- It is loaded through `App\Support\InvoiceSignature::dataUri()` and embedded as
  a data URI, so it works in dompdf (which cannot fetch app URLs) and requires
  no public URL or storage symlink. To change the signature, replace that file
  (a transparent PNG works best).
- The printed date is the **invoice date** (`App\Support\InvoiceSignature::date()`),
  falling back to `created_at` if an invoice somehow has no date. The PDF footer
  still shows the exact generation timestamp.

Invoices print the active **default** bank account configured in
**Bank Accounts** settings / `BankAccountSeeder`; fallback is all active
accounts when no default is set.

## Payments and status

Payments are recorded from the invoice detail page. Each entry stores amount,
method, reference, date, notes, recorder and (on reversal) reverser. A payment
can never exceed the outstanding balance; reversed payments restore it. Status
is derived, not manually set:

| Status | Meaning |
| --- | --- |
| `unpaid` | No completed payments |
| `partially paid` | Some payments, balance remains |
| `paid` | Balance is zero |
| `overdue` | Unpaid/partial and `due_date` has passed (derived at read time, no cron) |
| `cancelled` | Voided with reason; retained with full audit history |

Financial fields are locked as soon as `amount_paid > 0`; only contact details,
delivery details, due date and notes may still be edited. Cancelling is blocked
while payments exist — reverse them first. Paid invoices cannot be edited or
deleted; cancellation and soft-delete are likewise blocked. Duplication issues
a new number and copies **no** payment history.

## Sending and customer access

- **Email** — sends `ManualInvoiceMail` with the PDF attached, sets `sent_at`
  and the last sent channel/recipient, and includes the secure link.
- **WhatsApp** — opens `https://wa.me/<phone>?text=…` containing the signed link
  (there is no WhatsApp API integration in this app).
- **Link** — returns a `URL::temporarySignedRoute` valid for 30 days. The URL
  carries only a random 48-character `public_token`; no customer data or
  sequential id is exposed. The `signed` middleware rejects tampering.

The customer page shows invoice details, products, the embedded unit prices,
totals, payment history, outstanding balance, bank instructions and the same
signature block. No service-charge label or row is shown because the charge is
already inside each unit price. No marketplace login or registration is required.

## Separation from the marketplace

`manual_invoices.source` is always `manual_invoice`, so reports can identify the
channel. The service writes only to the four manual-invoice tables plus the
numbering sequence; it never touches `marketplace_orders`, `order_items`,
product stock or product prices. `tests/Feature/Admin/ManualInvoiceTest.php`
asserts this explicitly.

## Reporting

`/admin/manual-invoice-reports` provides daily/weekly/monthly grouping and
filters for date range, officer, customer and payment status, reporting total
invoiced, collected cash, outstanding balances, delivery fees and per-officer
performance. The embedded charge is included in the invoiced amount and is not
reported as a separate service-charge column. Export to CSV, XLSX (Maatwebsite)
or PDF. Date
grouping and payment filtering happen in PHP with `whereDate()` so SQLite and
MySQL behave identically. Manual invoice totals are never merged into the
marketplace order totals.

## Database

| Table | Contents |
| --- | --- |
| `manual_invoices` | Invoice header, customer snapshot, money columns, status, creator/updater/canceller, signed-link token, soft deletes |
| `manual_invoice_items` | Product snapshot, quantity, customer unit price, line discount/total, internal embedded-charge meta |
| `manual_invoice_payments` | Multiple payments per invoice with method/reference/date/notes and reversal metadata |
| `manual_invoice_activity_logs` | Per-invoice action trail |
| `manual_invoice_sequences` | One row per year, locked for safe numbering |

`admin_users.role` was widened from a three-value ENUM to `string(32)` so
`sales_officer` is storable on MySQL and SQLite. The down migration remaps
officers to `customer_support` before restoring the ENUM.

Every create/update/payment/cancel/send/delete action writes both a
`ManualInvoiceActivityLog` row and an `AdminAuditLog` entry via `AuditService`.

## Tests

```bash
php artisan test tests/Feature/Admin/ManualInvoiceTest.php
npx playwright test tests/Browser/manual-invoice.spec.js
```

The 43 feature tests cover permissions, customer selection/creation, catalogue
and manual lines, embedded hidden charges, all discount combinations, numbering, payments and
reversals, cancellation/deletion rules, duplicate behaviour, overdue derivation,
PDF/email/WhatsApp/link delivery, logo/contact branding, the signature block,
reporting and marketplace separation. The Playwright spec exercises create,
validation, live totals, payments and PDF download against the throwaway
`database/playwright.sqlite`
seeded by `BrowserTestSeeder` (never the production database).
