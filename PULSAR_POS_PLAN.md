# Pulsar POS: Architecture and Module Plan

_Draft, 2026-11-29. Edit freely._

## 1. What this is

Pulsar POS is the next version of **Triple-E Operation System** (Laravel 12 + Filament 5), rebuilt as a fresh codebase. It has a React frontend and a new **distribution management system** covering warehouse, routing, deliveries, collections and field agents.

## 2. Stack (chosen: Laravel + Inertia React)

- **Backend:** Laravel 12 (PHP 8.2+), spatie/laravel-permission for roles, MySQL.
- **Frontend:** React 19 + TypeScript via Inertia.js and Vite, Tailwind CSS + shadcn/ui, Recharts for dashboards.
- **Maps:** Leaflet + OpenStreetMap (free, no API key).
- **Field agent screens:** mobile-first Inertia pages, plus a small Sanctum JSON API for actions that must survive weak signal (deliveries, collections, check-ins).
- **Hosting:** one Laravel app, one Hostinger deploy, same as today.

## 3. Modules carried over

### From Triple-E (only source)

- POS with cash register sessions, cash breakdown, register adjustments, closing corrections, override approval
- Sales: multiple payments, withholding, surcharge, delivery fee, flat/percent item discounts, per-unit prices, reference numbers
- Void requests, exchanges, refund modes; date change requests with approval
- Quotations with approval and down payment, convert to sale
- Purchases: PO and SI numbers, partial receiving, purchase payments, supplier product prices
- Customers with payment terms and statement of account (SOA); supplier statements
- Expenses and miscellaneous expenses with categories and report groups
- Reports: sales, profit and loss, AR aging, AR summary, daily transactions, inventory, products, supplier price comparison, financial dashboard, custom report builder
- Audit log, roles and permissions

### Optional later phase

- HR: employees, attendance (ZKTeco devices), leave, payroll, cash advances, incentives
- Fleet: vehicles, maintenance, fuel logs (vehicles and drivers come early because distribution needs them)

## 4. Distribution management (new)

New Pulsar features, built on top of Triple-E's existing deliveries, drivers and vehicles.

### 4.1 Warehouse

- Multiple warehouses (new; Triple-E has a single stock pool). Types: main, branch, van. A delivery van/truck is a mobile warehouse, so van stock is always known.
- Stock per warehouse, optional bin locations, stock movement ledger for every in/out
- Stock transfers between warehouses with an in-transit state; stock adjustments; receiving against purchase orders; cycle counts with variance approval
- Pick lists and loading sheets generated from a trip

### 4.2 Routing

- Territories and areas; customers pinned on a map (latitude/longitude)
- Routes: ordered customer stops with visit days (e.g. every Mon and Thu)
- Trips: a route run on a date with vehicle, driver, helper and agent assigned
- Stop order auto-suggested by distance, adjustable by drag and drop

### 4.3 Deliveries

- Built from sales orders and attached to a trip; keeps Triple-E DR numbering
- Status: pending → picked → loaded → in transit → delivered / partially delivered / failed / returned
- Proof of delivery: photo, signature, GPS point, timestamp
- Undelivered items return to stock through a return
- Driver KPI dashboard carried over from Triple-E

### 4.4 Collections

- Collection lists per trip or agent, built from due open invoices
- Payment types: cash, cheque (with post-dated cheque tracking), GCash, bank transfer; official receipt number
- Remittance: agent turns over collections to cashier; expected vs actual with variance flags
- Each collection posts as a sale payment so AR aging and SOA stay correct

### 4.5 Field agents

- Agent types: sales agent (books orders), driver, collector; one person can have several
- Agent screens: today's stops, GPS check-in, take orders, van sales from van stock, deliver, collect
- Targets and commissions per agent, linked to KPI targets and incentives

## 5. Core data model additions

| Area        | Tables                                                                                                                                         |
| ----------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| Warehouse   | warehouses (type, vehicle_id), warehouse_stocks, bins, stock_movements, stock_transfers, stock_transfer_items, stock_counts, stock_count_items |
| Routing     | territories, areas, routes, route_stops, trips, trip_stops                                                                                     |
| Deliveries  | deliveries (+ trip_id, proof fields), delivery_items                                                                                           |
| Collections | collection_assignments, collections, remittances, remittance_items, cheques                                                                    |
| Agents      | agents (user_id, types, territory_id), agent_visits (check-in, GPS), agent_targets, agent_commissions                                          |
| Fleet       | vehicles, drivers                                                                                                                              |

## 6. Phases

1. **Foundation:** auth, roles, products, categories, unit prices, customers, suppliers, warehouses, stock
2. **POS and sales:** register sessions, POS screen, sales, payments, voids and exchanges, quotations
3. **Purchasing and money:** purchases, receiving, supplier payments, expenses, SOA
4. **Distribution:** warehouse ops, routes, trips, deliveries, collections, remittances, agent screens
5. **Reports and dashboards:** carried-over reports plus route performance, delivery success rate, collection efficiency, van stock
6. **Optional:** HR, payroll, attendance, fleet maintenance; data import from Triple-E

## 7. Open decisions

- [ ] Repo name: `blindmelon07/pulsar-pos`?
- [ ] Single company (like Triple-E) or several businesses on one install?
- [ ] HR, payroll and fleet maintenance in Pulsar, or stay in Triple-E?
- [ ] Import existing Triple-E data at launch?
