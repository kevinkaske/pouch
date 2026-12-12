# Changelog

Pouch is in early development. Until 1.0, minor versions may change the database schema and break compatibility;
each release says how to upgrade.

## 0.1.0 (unreleased)

First working version.

- First-run setup that creates the admin account and names the store, with optional sample data.
- Admin: dashboard, products (with one image each, inventory and draft/active/archived status), categories, orders
  (awaiting payment → paid → fulfilled, or cancelled with stock returned) and store settings.
- Storefront: home page, product listing with search and categories, product pages, session cart and guest checkout.
- Orders take stock in a database transaction, so the last item can't be sold twice.
- Manual payment only: orders are placed as "awaiting payment" with the merchant's payment instructions.
- Flat-rate shipping with an optional free-shipping threshold, and a single tax rate.
- Pouch design tokens, logo set and favicon. Storefront colors are separate from the admin's and set per store.
- Unit tests, and integration tests that run against MySQL.
