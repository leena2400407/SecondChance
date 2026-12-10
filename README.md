# SecondChance

Copy the SecondChance folder into XAMPP's htdocs and start Apache and MySQL.
Existing setup: keep your current sch database and local connection settings.
Fresh setup: create an empty sch database in phpMyAdmin and import database/SecondChance_Schema.sql.
The local defaults are in includes/environment.php; open http://localhost/SecondChance/.
Sign up to create a local account. To set up your own local admin, assign that account the admin role in phpMyAdmin and sign in again.

The Index price estimator uses KNN regression with synthetic sample prices. The
knowledge-base folder contains the prepared RAG documents.

Run these in Command Prompt from the project directory:

    C:\xampp\php\php.exe tests\admin-user-validation-test.php
    C:\xampp\php\php.exe tests\project-rules-test.php
    C:\xampp\php\php.exe tests\price-estimator-test.php
    C:\xampp\php\php.exe tests\cleanup-regression-test.php

## AI Price Check by name or photo (CLIP + OCR)

Photo identification runs in the browser using pretrained CLIP (Transformers.js
3.8.1, Xenova/clip-vit-base-patch32, WASM q8) and Tesseract.js 6.0.1. No Ollama,
Python server or API key is required. Internet access is required for initial
library/model downloads (and may be needed on later visits if not cached).
Photos selected in AI Price Check remain in the browser. Product listing uploads
are unchanged. The user must confirm a supported catalog item before pricing.
If the model is uncertain, verify the exact model or use name lookup. A board
alone cannot prove a full starter kit or a Raspberry Pi RAM variant.

The existing PHP KNN model and synthetic sample price CSV are unchanged. The
price API validates the selected catalog ID, condition and accessories. Estimates
are demonstration values, not validated market prices.

Run `node tests/product-vision-test.mjs` for decision-rule checks (not live model
inference). The V3 prototype has preliminary browser evidence; integrated browser
recognition and deployment still require a smoke test. Use the folder name
`SecondChance` to match the local base_url in includes/environment.php. Keep your
existing database and uploads; no migration is required for this AI change.

## Database Singleton (third design pattern)

`includes/Database.php` implements a request-scoped Singleton with a private
constructor, private static instance and public static getInstance(). The first
call creates the mysqli connection; subsequent calls reuse it. Cloning and
unserialization are blocked. `includes/db.php` still provides `$conn` and
loads the environment-specific database settings. All controllers and repositories
continue using their existing connection interface. No schema changes are needed.

With Apache/MySQL running in XAMPP, test the real connection (read-only):

    C:\xampp\php\php.exe tests\database-singleton-test.php

For an isolated test without a MySQL server or mysqli extension:

    php -n tests/database-singleton-test.php --stub

The stub test checks instance reuse, not actual server connectivity. The
Singleton is per PHP request, not a single connection across all website visitors.

## GitHub and InfinityFree deployment

The repository contains one source code version for local and hosted use.
Without includes/hosting-config.php, XAMPP defaults are used. For hosting, copy
includes/hosting-config.example.php to includes/hosting-config.php and fill in
the private hosting credentials, or reuse the private file from the prepared
InfinityFree package. Do not put that private file in Git. The hosted base URL
is the domain root. The existing local and hosted databases need not be imported
again. Use the existing database only in its own environment.

Deploy only the runtime files directly into htdocs, including .htaccess files
and the private hosting configuration. Do not deploy .git, tests, database,
knowledge-base, README.md, ZIP archives or local user-generated data. Keep
data and uploads directories writable. Git ignores runtime reviews and product
uploads; if previously tracked, remove them from the index without deleting
local files. A clean checkout starts without reviews or uploaded products; the
application creates storage as needed. Verify HTTPS and database connectivity
on the host.
