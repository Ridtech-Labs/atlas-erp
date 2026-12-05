# Northstar Client Demonstration Runbook

This runbook is for the isolated local demonstration environment only.

## Safety Boundary

- Worktree: `/Users/ridwankadri/Desktop/code/atlas-erp-demo`
- Database: `atlas_erp_demo`
- URL: `http://127.0.0.1:8001/login/northstar`
- Do not use `atlas_erp`, the development worktree, or `composer run db:reset`.
- Passwords are stored locally only in `storage/app/private/demo-credentials.txt` with owner-only permissions. They are never committed.

## Start

```bash
cd /Users/ridwankadri/Desktop/code/atlas-erp-demo
php artisan serve --host=127.0.0.1 --port=8001
```

Open the Northstar login URL. If assets are stale, stop the server and run:

```bash
npm run build
php artisan optimize:clear
```

## Demo Accounts

Use the account identifiers below and obtain their passwords only from the private credential file.

| Account | Role | Demonstration purpose |
| --- | --- | --- |
| `admin@northstar.demo` | Company Administrator | Main walkthrough and settings |
| `operations@northstar.demo` | Operations Manager | Jobs, fleet, Waybills |
| `finance@northstar.demo` | Finance Manager | Rates, batches, records, dashboard |
| `dataentry@northstar.demo` | Data Entry Clerk | Restricted operational entry |
| `warehouse@northstar.demo` | Warehouse Manager | Read-only warehouse access |

## Presentation Flow (20-25 Minutes)

1. Sign in at `/login/northstar`; show tenant branding and Atlas attribution.
2. Dashboard: explain operational controls and role-aware navigation.
3. CRM: open `MER-001` Meridian Port Services; show the primary contact and Tema Terminal site.
4. Jobs: open `JOB-00001` and `JOB-00002` for the completed machinery and trucking stories.
5. Fleet: show `NS-RS-101`, its returned assignment, and Fleet Utilization.
6. Evidence: show Job Card `NS-JC-1001` and Waybill `NS-WB-1001` as Billing Ready.
7. Finance: show `NS-RA-HM-2026`, `NS-RA-TRIP-2026`, prepared Billing Batches, and the paid Billing Record.
8. Inventory: show `NS-FLT-001` with receipt, issue, and adjustment history, then Warehouses and Storage Locations.
9. Optionally sign in as Finance Manager or Warehouse Manager to demonstrate scoped access.

## Known Dataset

- Tenant: Northstar Industrial Services
- Company: Northstar Logistics Ghana (`NSL-001`)
- Clients: 4, each with a contact and site
- Jobs: 2 completed jobs
- Fleet: 2 active assets
- Finance: 2 prepared Billing Batches and 1 paid Billing Record
- Inventory: 6 active items and 7 immutable movements
- Warehouses: 2, each with a default Storage Location

## Recovery

Snapshot: `storage/app/private/backups/northstar-demo-20261205.dump`

Verify the target database before restoring. This overwrites only the isolated demo database.

```bash
cd /Users/ridwankadri/Desktop/code/atlas-erp-demo
php artisan tinker --execute="dump(DB::connection()->getDatabaseName())"
pg_restore --clean --if-exists --dbname=atlas_erp_demo storage/app/private/backups/northstar-demo-20261205.dump
php artisan optimize:clear
```

## Deferred Beyond V1

- Multi-location stock allocation and transfers
- Procurement, purchase orders, and supplier invoices
- Inventory valuation and costing
- Maintenance work orders and automatic spare-parts consumption
- Production email and queue infrastructure
