# Notes for coding agents

Pouch is an e-commerce app built on the [Pooch](https://github.com/kevinkaske/pooch) PHP framework (installed by
Composer in `vendor/kevinkaske/pooch`). Read Pooch's README there before adding framework-level code: routing,
controllers, views, CSRF, sessions, assets and jobs all follow its conventions. Don't invent framework APIs.

- **Brand:** `docs/BRANDING.md` is the source of truth for names, copy, colors and logo use.
- **Routing:** Pooch routes `/controller/action/id`. Pretty storefront and admin URLs are listed in `config/routes.php`.
  Fixed paths go before `:id` paths.
- **Controllers:** admin controllers extend `AdminController` (in `controllers/application_controller.php`), which
  requires a signed-in admin. Keep helpers `private`/`protected`: every public method is a URL. List every action that
  changes data in `$post_only_actions`.
- **Business logic** lives in `lib/pouch/` as small classes (`PouchCart`, `PouchOrders`, `PouchCatalog`…), loaded by
  `lib/autoload.php`. Keep it there, not in controllers or views, and cover it with tests.
- **Money** is always integer minor units (`*_cents` columns). Never use floats for amounts.
- **Views** escape everything with `h()`. Failed form posts re-render the form from the post action's view, so `new`
  and `create` (and `edit`/`update`) views include the same `_form` partial.
- **Styles:** `--pouch-*` tokens are for the Pouch platform UI (admin, setup, sign-in); `--store-*` tokens are for
  merchant storefronts. Don't use Pouch brand tokens in storefront styles.
- **Plugins** live in `plugins/{id}/` (`plugin.json` and a `PouchPlugin` class); see `docs/PLUGINS.md`. Features that
  belong to one outside service (a shipping or accounting integration, say) should be plugins, not core code.
- **Schema changes** are Phinx migrations in `migrations/`.
- **Payments:** never handle or store raw card details. Future payment work should use a provider's hosted or
  tokenized flow. New payment providers should be plugins (`paymentProviders()`, see `docs/PLUGINS.md`), not core code.

Checks: `composer lint` and `composer test` (set `POUCH_TEST_DB=pouch_test` to include the database tests).
