# Dealer and staff workspace

On a new or existing staging database, install the application's base schema, then import `dealer_workspace.sql` before opening `/workspace/`. The migration creates two additional tables and can run again. Existing accounts, inventory and customer orders are preserved.

Sign in with the existing admin account to create catalogue, dispatch or finance employees, change their roles, disable access and approve dealer applications. Dealers apply from the storefront's Sell on Fixit Drive link. They sign in using the credentials supplied in their application. Approval creates a seller record; each application has its own server-assigned seller ID.

An approved dealer can submit an initial price and stock quantity for an active master part and condition. Catalogue staff approve or reject submissions. Approval inserts a live offer used by the current storefront bootstrap and checkout. Existing published offers are protected against accidental replacement. Dispatch and finance have read-only queue and register views in this increment.

Run `python3 tests/workspace.py` and `python3 tests/prepaid.py` with a PHP CLI that supports PDO SQLite. Set PHP to the executable path if required. To exercise the workspace in Chromium as well, set CHROMIUM to the browser executable and install Python Playwright.


## Dealer inventory upgrade

For a database created before dealer inventory support, import dealer_inventory.sql once before deploying this revision. Fresh installs using the updated base schema already contain these inventory objects. Keep the dealer_workspace.sql step for either installation.

Dealers can add received units, pause and resume sales, request reviewed price changes and submit missing master parts. Pausing preserves available units and blocks new reservations. Catalogue reviewers link a master request to an active part after validating its fitment in the catalogue. Each decision records the reviewer. Existing orders retain their recorded prices. On upgrade, customers are prompted to reselect legacy cart lines that lack a stable dealer and condition identifier.
